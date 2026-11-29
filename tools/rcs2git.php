<?php
if (file_exists(dirname(__DIR__) . '/vendor/autoload.php')) {
    require dirname(__DIR__) . '/vendor/autoload.php';
} else {
    require dirname(__DIR__, 4) . '/vendor/autoload.php';
}
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\ProgressBar;

class rcs2git extends Command
{
    protected function configure() : void
    {
        $this->setName('convert')
            ->setDescription('Convert rcs directory to git')
            ->addArgument('dir', InputArgument::REQUIRED, 'The directory to convert')
            ->addOption('bindir', 'b', InputOption::VALUE_REQUIRED, 'The directory containing the RCS executables', '/usr/bin/');
    }

    protected function execute(InputInterface $input, OutputInterface $output) : int
    {
        $dir = realpath($input->getArgument('dir'));
        if ($dir === false || !is_dir($dir)) {
            throw new RuntimeException($input->getArgument('dir') . ' is not a directory');
        }
        $dir .= '/';
        $bindir = rtrim($input->getOption('bindir'), '/') . '/';

        if (file_exists($dir . '.git')) {
            throw new RuntimeException('Git repo already exists');
        }
        $git = 'git -C ' . escapeshellarg($dir);
        $this->exec($git . ' init -q', $output);
        // keep the original RCS files out of git
        file_put_contents($dir . '.git/info/exclude', "*,v\n", FILE_APPEND);
        $email = exec($git . ' config user.email');
        $user = exec($git . ' config user.name');
        if (!$email) {
            $user = get_current_user();
            $email = $user . '@localhost';
        }
        $this->exec($git . ' config user.email ' . escapeshellarg($email), $output);
        $this->exec($git . ' config user.name ' . escapeshellarg($user), $output);

        // root dir + 16 subdirs + 256 subsubdirs
        $progress = new ProgressBar($output, 273);
        $progress->start();

        $files = $revisions = 0;

        $it = new RecursiveDirectoryIterator($dir);
        foreach (new RecursiveIteratorIterator($it) as $file) {
            /** @var SplFileInfo $file */
            if ($file->getType() !== 'file') {
                if (!str_starts_with($file->getPath(), $dir . '.git')) {
                    if ($file->getBasename() === '.') {
                        $progress->advance();
                    }
                }
                continue;
            }

            if (!str_ends_with($file->getBasename(), ',v')) {
                continue;
            }

            $rcsfile = $file->getPathname();
            $filename = substr($rcsfile, 0, -2);
            if (file_exists($filename)) {
                unlink($filename);
            }
            $backend = $this->get_backend($filename, $dir, $bindir);
            $history = $backend->get_history();
            $current = $history->get_first();
            if (empty($current)) {
                $output->writeln('Could not find revisions in ' . $rcsfile);
                continue;
            }
            $files++;

            do {
                if (!$this->exec($bindir . 'co -q -f -r' . escapeshellarg($current['revision']) . ' ' . escapeshellarg($filename), $output)) {
                    $output->writeln('Could not check out revision ' . $current['revision'] . ' in ' . $rcsfile);
                    continue 2;
                }

                $this->exec($git . ' add ' . escapeshellarg(substr($filename, strlen($dir))), $output);

                $author = escapeshellarg($current['user'] . ' <' . $current['user'] . '@' . $current['ip'] . '>');
                $cmd = $git . ' commit -q --allow-empty-message -m ' . escapeshellarg((string) $current['message']) .
                       ' --author ' . $author . ' --date ' . escapeshellarg('@' . $current['date']);
                $this->exec($cmd, $output);
                $revisions++;
            } while ($current = $history->get_next($current['revision']));
        }
        $progress->finish();
        $output->writeln("\nConverted <info>" . $revisions . '</info> revisions in <comment>' . $files . '</comment> files');

        return 0;
    }

    private function exec(string $command, OutputInterface $output) : bool
    {
        $stat = $out = null;
        exec($command . ' 2>&1', $out, $stat);
        if ($stat != 0) {
            $output->writeln($command . ' failed with:');
            array_map($output->writeln(...), $out);
            return false;
        }
        return true;
    }

    private function get_backend(string $filename, string $dir, string $bindir) : midcom_services_rcs_backend_rcs
    {
        $conf = new midcom_config;
        $conf->set('midcom_services_rcs_enable', true);
        $conf->set('midcom_services_rcs_root', $dir);
        $conf->set('midcom_services_rcs_bin_dir', $bindir);
        return new rcs2git_backend($filename, new midcom_services_rcs_config($conf));
    }
}

/**
 * The regular backend needs a DBA object, but we only have the filename
 */
class rcs2git_backend extends midcom_services_rcs_backend_rcs
{
    public function __construct(private readonly string $filename, midcom_services_rcs_config $config)
    {
        $this->config = $config;
    }

    protected function generate_filename() : string
    {
        return $this->filename;
    }
}

(new Application('rcs2git', '1.0.0'))
    ->addCommand(new rcs2git)
    ->getApplication()
    ->run();