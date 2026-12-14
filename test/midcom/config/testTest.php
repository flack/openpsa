<?php
/**
 * @package openpsa.test
 * @author CONTENT CONTROL https://contentcontrol.berlin
 * @copyright CONTENT CONTROL https://contentcontrol.berlin
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace test\midcom\config;

use PHPUnit\Framework\TestCase;
use midcom;
use midcom_config_test;
use midcom_connection;
use midgard_user;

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

    private function has_admin_warning() : bool
    {
        $runner = new midcom_config_test;
        return (function() {
            $this->section = 'midcom';
            $this->check_default_admin();
            return array_key_exists('Default admin account', $this->messages['midcom']);
        })->call($runner);
    }

    public function test_check_default_admin()
    {
        // the test DB is set up with the default admin/password account
        $this->assertTrue($this->has_admin_warning());

        $user = new midgard_user([
            'login' => 'admin',
            'authtype' => midcom::get()->config->get('auth_type'),
        ]);
        $password = $user->password;
        $user->password = midcom_connection::prepare_password('something else');
        $user->update();

        $this->assertFalse($this->has_admin_warning());

        $user->password = $password;
        $user->login = 'not-admin';
        $user->update();

        $this->assertFalse($this->has_admin_warning());

        $user->login = 'admin';
        $user->update();
    }
}
