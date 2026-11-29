<?php
/**
 * @package openpsa.test
 * @author CONTENT CONTROL https://contentcontrol.berlin
 * @copyright CONTENT CONTROL https://contentcontrol.berlin
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace test\midcom\config;

use PHPUnit\Framework\TestCase;
use midcom_config_test;

/**
 * OpenPSA testcase
 *
 * @package openpsa.test
 */
class testTest extends TestCase
{
    private function run_check(string $root) : ?string
    {
        // some closure trickery to call a private method
        return (fn() => $this->check_git_repo($root))->call(new midcom_config_test);
    }

    public function test_check_git_repo()
    {
        $root = OPENPSA2_UNITTEST_OUTPUT_DIR . '/config_testTest';
        if (file_exists($root)) {
            exec('rm -rf ' . escapeshellarg($root));
        }
        mkdir($root);

        $this->assertNull($this->run_check($root));

        // .git dir without HEAD, config etc.
        mkdir($root . '/.git/objects', 0777, true);
        $this->assertNotNull($this->run_check($root));

        exec('rm -rf ' . escapeshellarg($root . '/.git'));
        exec('git -C ' . escapeshellarg($root) . ' init -q');
        $this->assertNull($this->run_check($root));
    }
}
