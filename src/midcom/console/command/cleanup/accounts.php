<?php
/**
 * @package midcom.console
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace midcom\console\command\cleanup;

use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\Query\Expr\Join;
use midgard\portable\storage\connection;
use midgard\portable\api\error\exception as mgd_exception;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use midcom_core_account;
use midcom_services_auth;
use midgard_object_class;
use midgard_query_builder;
use midgard_user;

/**
 * Find (and optionally delete) accounts whose person is empty, missing or deleted
 *
 * @package midcom.console
 */
#[AsCommand(
    name: 'midcom:cleanup:accounts',
    description: 'Check for accounts whose person does not exist',
    aliases: ['accountcleanup']
)]
class accounts extends Command
{
    public function __construct(private readonly midcom_services_auth $auth)
    {
        parent::__construct();
    }

    protected function configure() : void
    {
        $this->addOption('delete', null, InputOption::VALUE_NONE, 'Delete accounts with missing person objects');
        $this->addOption('include-empty', null, InputOption::VALUE_NONE, 'Also delete accounts with no person set (together with --delete)');
        $this->addOption('login-prefix', null, InputOption::VALUE_REQUIRED, 'Filter accounts by username starting with prefix');
    }

    protected function execute(InputInterface $input, OutputInterface $output) : int
    {
        $delete = $input->getOption('delete');
        $include_empty = $input->getOption('include-empty');
        if ($include_empty && !$delete) {
            $output->writeln('<error>--include-empty can only be used together with --delete</error>');
            return Command::INVALID;
        }

        $this->auth->request_sudo('midcom.core');
        try {
            $missing = $unset = [];
            $prefix = (string) $input->getOption('login-prefix');
            foreach ($this->find_orphaned() as $user) {
                if (!str_starts_with($user->login, $prefix)) {
                    continue;
                }
                if (!$user->person) {
                    $unset[] = $user;
                } elseif ($reason = $this->get_reason($user)) {
                    $missing[] = [$user, $reason];
                }
            }

            $output->writeln("Found <info>" . count($missing) . "</info> account(s) with invalid person objects");
            if ($missing) {
                $table = new Table($output);
                $table->setHeaders(['Login', 'Authtype', 'Reason']);
                foreach ($missing as [$user, $reason]) {
                    $table->addRow([$user->login, $user->authtype, $reason]);
                }
                $table->render();
            }

            $output->writeln("Found <info>" . count($unset) . "</info> account(s) without person set");
            if ($unset) {
                $table = new Table($output);
                $table->setHeaders(['Login', 'Authtype']);
                foreach ($unset as $user) {
                    $table->addRow([$user->login, $user->authtype]);
                }
                $table->render();
            }

            $to_delete = $delete ? array_column($missing, 0) : [];
            if ($include_empty) {
                $to_delete = array_merge($to_delete, $unset);
            }

            $errors = [];
            if ($to_delete) {
                $output->writeln('<comment>Deleting accounts</comment>');
                $progress = new ProgressBar($output);
                foreach ($progress->iterate($to_delete) as $user) {
                    $account = new midcom_core_account($user);
                    if (!$account->delete()) {
                        $errors[] = "Could not delete account {$user->login}: " . \midcom_connection::get_error_string();
                    }
                }
                $output->writeln('');
                foreach ($errors as $error) {
                    $output->writeln("<error>{$error}</error>");
                }
                $output->writeln("Deleted <info>" . (count($to_delete) - count($errors)) . "</info> account(s)");
            }
            return $errors ? Command::FAILURE : Command::SUCCESS;
        } finally {
            $this->auth->drop_sudo();
        }
    }

    private function get_reason(midgard_user $user) : ?string
    {
        try {
            midgard_object_class::get_object_by_guid($user->person);
        } catch (mgd_exception $e) {
            return match ($e->getCode()) {
                // inactive account on deleted person is fine, i.e. doesn't count as error
                MGD_ERR_OBJECT_DELETED => $user->active ? 'Person deleted' : null,
                MGD_ERR_OBJECT_PURGED => 'Person purged',
                MGD_ERR_NOT_EXISTS => $this->get_not_exists_reason($user->person),
                default => 'Person could not be loaded: ' . $e->getMessage()
            };
        }
        return null;
    }

    private function get_not_exists_reason(string $guid) : string
    {
        $type = connection::get_em()
            ->createQuery('SELECT r.typename from midgard_repligard r WHERE r.guid = ?1')
            ->setParameter(1, $guid)
            ->getOneOrNullResult(AbstractQuery::HYDRATE_SINGLE_SCALAR);

        if (!$type) {
            $qb = new midgard_query_builder('midgard_person');
            $qb->add_constraint('guid', '=', $guid);
            $qb->include_deleted();
            $person = $qb->execute()[0] ?? null;
            if (!$person) {
                return 'No repligard or person row';
            }
            return 'No repligard entry, but ' . ($person->metadata->deleted ? 'deleted' : '') . ' person row exists';
        }
        return "Repligard entry for {$type} without object";
    }

    /**
     * @return midgard_user[]
     */
    private function find_orphaned() : array
    {
        $qb = new midgard_query_builder('midgard_user');
        $qb->add_order('login');
        $qb->get_doctrine()
            ->leftJoin('midgard_person', 'p', Join::WITH, 'p.guid = c.person')
            ->andWhere('p.id IS NULL');

        return $qb->execute();
    }
}
