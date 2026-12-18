<?php
/**
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace midcom\console\test\cleanup;

use openpsa_testcase;
use midcom;
use midcom_core_account;
use midcom_db_person;
use midgard_person;
use midgard_user;
use midgard\portable\storage\connection;
use midgard_query_builder;
use midcom\console\command\cleanup\accounts;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class accountsTest extends openpsa_testcase
{
    public function test_execute()
    {
        $prefix = uniqid('orphan');
        // all accounts get the prefix, so runs can be limited to them with --login-prefix
        $valid = $this->create_prefixed_user($prefix . '-valid');
        $valid_login = $prefix . '-valid';

        $unset_guid = $this->create_account($prefix . '-no-person', '');
        $no_repligard = $this->create_deleted_person_without_repligard();
        $no_row = $this->create_person_without_row();
        // login suffix => [person GUID, expected reason]
        $cases = [
            '-unknown-guid' => [bin2hex(random_bytes(16)), 'No repligard or person row'],
            '-missing-repligard' => [$no_repligard, 'No repligard entry, but deleted person row exists'],
            '-missing-row' => [$no_row, 'Repligard entry for midgard_person without object'],
        ];
        $expected = [];
        foreach ($cases as $suffix => [$person, $reason]) {
            $expected[$this->create_account($prefix . $suffix, $person)] = [$prefix . $suffix, $reason];
        }
        $expected += $this->create_removed_user($prefix . '-deleted', 'delete', 'Person deleted');
        $expected += $this->create_removed_user($prefix . '-purged', 'purge', 'Person purged');
        // inactive accounts of deleted persons are fine
        $inactive = $this->create_removed_user($prefix . '-inactive', 'delete', '', false);
        $inactive_login = reset($inactive)[0];

        $tester = new CommandTester(new accounts(midcom::get()->auth));
        $tester->execute(['--login-prefix' => $prefix]);
        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $display = $tester->getDisplay();
        [$missing_section, $unset_section] = explode('account(s) without person set', $display);
        foreach ($expected as [$login, $reason]) {
            $this->assertMatchesRegularExpression('/^\| ' . preg_quote($login, '/') . ' +\| [^|]+\| ' . preg_quote($reason, '/') . ' +\|/m', $missing_section);
        }
        $this->assertStringNotContainsString($prefix . '-no-person', $missing_section);
        $this->assertStringContainsString($prefix . '-no-person', $unset_section);
        $this->assertStringNotContainsString($valid_login, $display);
        $this->assertStringNotContainsString($inactive_login, $display);
        $this->assertSame([], array_diff([$unset_guid, ...array_keys($expected)], $this->get_account_guids()));

        // --include-empty needs --delete
        $tester->execute(['--include-empty' => true, '--login-prefix' => $prefix]);
        $this->assertSame(Command::INVALID, $tester->getStatusCode());
        $this->assertContains($unset_guid, $this->get_account_guids());

        // --login-prefix limits listing and deletion
        $tester->execute(['--delete' => true, '--include-empty' => true, '--login-prefix' => $prefix . '-unknown']);
        $display = $tester->getDisplay();
        $this->assertStringContainsString('Found 1 account(s) with invalid person objects', $display);
        $this->assertStringContainsString('Found 0 account(s) without person set', $display);
        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $remaining = $this->get_account_guids();
        $unknown_guid = array_search([$prefix . '-unknown-guid', 'No repligard or person row'], $expected);
        $this->assertNotContains($unknown_guid, $remaining);
        unset($expected[$unknown_guid]);
        $this->assertSame([], array_diff([$unset_guid, ...array_keys($expected)], $remaining));

        // --delete keeps accounts without person set
        $tester->execute(['--delete' => true, '--login-prefix' => $prefix]);
        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $remaining = $this->get_account_guids();
        $this->assertSame([], array_intersect(array_keys($expected), $remaining));
        $this->assertContains($unset_guid, $remaining);
        $this->assertContains((new midcom_core_account($valid))->get_guid(), $remaining);
        $this->assertContains(key($inactive), $remaining);

        $tester->execute(['--delete' => true, '--include-empty' => true, '--login-prefix' => $prefix]);
        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $remaining = $this->get_account_guids();
        $this->assertNotContains($unset_guid, $remaining);
        $this->assertContains((new midcom_core_account($valid))->get_guid(), $remaining);
        $this->assertContains(key($inactive), $remaining);

        $tester->execute(['--login-prefix' => $prefix]);
        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertStringContainsString('Found 0 account(s) with invalid person objects', $tester->getDisplay());
        $this->assertStringContainsString('Found 0 account(s) without person set', $tester->getDisplay());
    }

    private function create_account(string $login, string $person, bool $active = true) : string
    {
        $user = new midgard_user;
        $user->login = $login;
        $user->active = $active;
        $user->authtype = midcom::get()->config->get('auth_type');
        $user->person = $person;
        $this->assertTrue($user->create());
        return $user->guid;
    }

    private function create_prefixed_user(string $login) : midcom_db_person
    {
        $person = $this->create_user();
        $account = new midcom_core_account($person);
        $account->set_username($login);
        $this->assertTrue($this->sudo($account->save(...)));
        return $person;
    }

    /**
     * Creates an account for a deleted or purged person
     *
     * @param string $method delete or purge
     */
    private function create_removed_user(string $login, string $method, string $reason, bool $active = true) : array
    {
        $person = new midgard_person;
        $this->assertTrue($person->create());
        $this->assertTrue($person->delete());
        if ($method === 'purge') {
            $this->assertTrue($person->purge());
        }
        return [$this->create_account($login, $person->guid, $active) => [$login, $reason]];
    }

    /**
     * Creates a person and removes its row behind midgard's back, so only the repligard entry remains
     */
    private function create_person_without_row() : string
    {
        $person = new midgard_person;
        $this->assertTrue($person->create());
        $this->delete_row('midgard_person', $person->guid);
        return $person->guid;
    }

    /**
     * Creates a deleted person and removes its repligard entry, so only the (deleted) row remains
     */
    private function create_deleted_person_without_repligard() : string
    {
        $person = new midgard_person;
        $this->assertTrue($person->create());
        $this->assertTrue($person->delete());
        $this->delete_row('midgard_repligard', $person->guid);
        return $person->guid;
    }

    private function delete_row(string $type, string $guid)
    {
        $em = connection::get_em();
        $table = $em->getClassMetadata(connection::get_fqcn($type))->getTableName();
        $em->getConnection()->executeStatement("DELETE FROM {$table} WHERE guid = ?", [$guid]);
        $em->clear();
    }

    private function get_account_guids() : array
    {
        $qb = new midgard_query_builder('midgard_user');
        return array_column($qb->execute(), 'guid');
    }
}
