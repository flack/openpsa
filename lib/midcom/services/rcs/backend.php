<?php
/**
 * @author tarjei huse
 * @package midcom.services.rcs
 * @copyright The Midgard Project, http://www.midgard-project.org
 * @license http://www.gnu.org/licenses/lgpl.html GNU Lesser General Public License
 */

use midcom\datamanager\datamanager;
use midcom\datamanager\schemabuilder;
use midcom\datamanager\schemadb;

/**
 * @package midcom.services.rcs
 */
abstract class midcom_services_rcs_backend
{
    private ?midcom_services_rcs_history $history = null;

    protected midcom_core_dbaobject $object;

    protected midcom_services_rcs_config $config;

    public function __construct(midcom_core_dbaobject $object, midcom_services_rcs_config $config)
    {
        $this->object = $object;
        $this->config = $config;
        $this->test_config();
    }

    protected function test_config()
    {
        if (!is_writable($this->config->get_rootdir())) {
            throw new midcom_error("The root directory {$this->config->get_rootdir()} is not writable!");
        }
    }

    protected function generate_filename() : string
    {
        $guid = $this->object->guid;
        // Keep files organized to subfolders to keep filesystem sane
        $dirpath = $this->config->get_rootdir() . "/{$guid[0]}/{$guid[1]}";
        if (!file_exists($dirpath)) {
            debug_add("Directory {$dirpath} does not exist, attempting to create", MIDCOM_LOG_INFO);
            mkdir($dirpath, 0777, true);
        }
        return "{$dirpath}/{$guid}";
    }

    protected function read_handle(string $command) : array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        if ($error !== '') {
            debug_add("Command '{$command}' wrote to stderr: " . trim($error), MIDCOM_LOG_ERROR);
        }
        return explode("\n", $output);
    }

    protected function run_command(string $command)
    {
        $status = $output = null;
        $command .= ' 2>&1';
        debug_add("Executing '{$command}'");
        exec($command, $output, $status);
        if ($status !== 0) {
            debug_print_r('Got output: ', $output);
            throw new midcom_error("Command '{$command}' returned with status {$status}:" . implode("\n", $output), MIDCOM_LOG_WARN);
        }
    }

    protected function write_object(string $filename)
    {
        $mapper = new midcom_helper_exporter_xml;
        file_put_contents($filename, $mapper->object2data($this->object));
    }

    /**
     * Save a revision of an object, or create a revision if none exists
     */
    abstract public function update(string $user_id, string $updatemessage = '');

    /**
     * Get a revision
     */
    abstract public function get_revision(string $revision) : array;

    /**
     * Lists the number of changes that has been done to the object
     * Order: The first entry is the newest.
     */
    abstract protected function load_history() : array;

    public function get_history() : midcom_services_rcs_history
    {
        if ($this->history === null) {
            $revisions = $this->load_history();
            $this->history = new midcom_services_rcs_history($revisions);
        }

        return $this->history;
    }

    /**
     * Get a html diff between two versions.
     */
    public function get_diff(string $from_revision, string $to_revision, ?schemadb $schemadb = null) : array
    {
        $from = $this->get_revision($from_revision);
        $to = $this->get_revision($to_revision);
        $from_version = $this->history->get($from_revision)['version'] ?? $from_revision;
        $to_version = $this->history->get($to_revision)['version'] ?? $to_revision;
        $schemadb ??= (new schemabuilder($this->object))->create(null);

        $return = [];

        $dm = new datamanager($schemadb);
        $from_dm = $dm
            ->set_defaults($from)
            ->set_storage(new $this->object->__midcom_class_name__)
            ->render('plaintext');
        $to_dm = $dm
            ->set_defaults($to)
            ->set_storage(new $this->object->__midcom_class_name__)
            ->render('plaintext');
        $fields = $dm->get_schema()->get('fields');
        $dm_renderer = $dm->get_renderer();

        foreach ($from_dm as $attribute => $from_value) {
            if (is_array($from_value)) {
                continue;
            }

            $entry = [
                'title' => $dm_renderer->humanize($fields[$attribute]['title'] ?: $attribute),
                'old' => $from_value,
                'new' => $to_dm[$attribute] ?? ''
            ];

            if ($entry['old'] != $entry['new']) {
                $lines1 = explode("\n", $entry['old']);
                $lines2 = explode("\n", $entry['new']);

                $renderer = new Diff_Renderer_Html_SideBySide([
                    'old' => $from_version,
                    'new' => $to_version
                ]);

                $diff = new Diff($lines1, $lines2);
                // Run the diff
                $entry['diff'] = $diff->render($renderer);
            }
            $return[$attribute] = $entry;
        }

        return $return;
    }

    /**
     * Restore an object to a certain revision.
     */
    public function restore_to_revision(string $revision) : bool
    {
        $new = $this->get_revision($revision);
        $mapper = new midcom_helper_exporter_xml();
        $this->object = $mapper->data2object($new, $this->object);
        $this->object->set_rcs_message("Reverted to revision {$revision}");

        return $this->object->update();
    }
}
