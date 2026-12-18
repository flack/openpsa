<?php
/**
 * @package openpsa.test
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace test\midgard\admin\user\handler\user;

use midcom_db_person;
use midcom_core_account;
use midgard_user;
use midgard_query_builder;
use openpsa_testcase;
use midcom;

/**
 * OpenPSA testcase
 *
 * @package openpsa.test
 */
class accountTest extends openpsa_testcase
{
    protected static midcom_db_person $_user;

    public static function setUpBeforeClass() : void
    {
        self::$_user = self::create_user();
    }

    private function get_account_guid() : string
    {
        return (new midcom_core_account(self::$_user))->get_guid();
    }

    private function create_orphaned_account() : midgard_user
    {
        $user = new midgard_user;
        $user->login = uniqid('orphan');
        $user->authtype = midcom::get()->config->get('auth_type');
        $this->assertTrue($user->create());
        return $user;
    }

    private function account_exists(string $guid) : bool
    {
        $qb = new midgard_query_builder('midgard_user');
        $qb->add_constraint('guid', '=', $guid);
        return $qb->count() > 0;
    }

    public function testHandler_edit()
    {
        midcom::get()->auth->request_sudo('midgard.admin.user');

        $data = $this->run_handler('net.nehmer.static', '__mfa/asgard_midgard.admin.user/account/' . $this->get_account_guid() . '/');
        $this->assertEquals('user_edit_account', $data['handler_id']);
        $this->assertEquals(midcom::get()->i18n->get_string('edit account', 'midgard.admin.user'), $data['view_title']);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_edit_active()
    {
        $person = $this->create_user();
        midcom::get()->auth->request_sudo('midgard.admin.user');
        $guid = (new midcom_core_account($person))->get_guid();

        $this->submit_dm_form('controller', ['active' => false], 'net.nehmer.static', '__mfa/asgard_midgard.admin.user/account/' . $guid . '/');
        $this->assertFalse((new midcom_core_account($person))->is_active());

        $this->submit_dm_form('controller', ['active' => true], 'net.nehmer.static', '__mfa/asgard_midgard.admin.user/account/' . $guid . '/');
        $this->assertTrue((new midcom_core_account($person))->is_active());

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_create()
    {
        $person = $this->create_object(midcom_db_person::class);
        midcom::get()->auth->request_sudo('midgard.admin.user');

        $data = $this->run_handler('net.nehmer.static', '__mfa/asgard_midgard.admin.user/account/create/' . $person->guid . '/');
        $this->assertEquals('user_create_account', $data['handler_id']);

        // person with account is redirected to edit
        $url = $this->run_relocate_handler('net.nehmer.static', '__mfa/asgard_midgard.admin.user/account/create/' . self::$_user->guid . '/');
        $this->assertEquals('__mfa/asgard_midgard.admin.user/account/' . $this->get_account_guid() . '/', $url);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_delete()
    {
        midcom::get()->auth->request_sudo('midgard.admin.user');

        $data = $this->run_handler('net.nehmer.static', '__mfa/asgard_midgard.admin.user/account/delete/' . $this->get_account_guid() . '/');
        $this->assertEquals('user_delete_account', $data['handler_id']);
        $this->assertEquals(midcom::get()->i18n->get_string('delete account', 'midgard.admin.user'), $data['view_title']);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_edit_orphaned()
    {
        midcom::get()->auth->request_sudo('midgard.admin.user');
        $user = $this->create_orphaned_account();
        $login = $user->login . '-renamed';

        $url = $this->submit_dm_form('controller', ['username' => $login], 'net.nehmer.static', '__mfa/asgard_midgard.admin.user/account/' . $user->guid . '/');
        $this->assertEquals('/__mfa/asgard_midgard.admin.user/', $url);

        $user = new midgard_user(['login' => $login, 'authtype' => midcom::get()->config->get('auth_type')]);
        $user->delete();
        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_delete_orphaned()
    {
        midcom::get()->auth->request_sudo('midgard.admin.user');
        $user = $this->create_orphaned_account();

        $url = $this->submit_dm_form('controller', [], 'net.nehmer.static', '__mfa/asgard_midgard.admin.user/account/delete/' . $user->guid . '/', 'delete');
        $this->assertEquals('/__mfa/asgard_midgard.admin.user/', $url);
        $this->assertFalse($this->account_exists($user->guid));

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_passwords()
    {
        midcom::get()->auth->request_sudo('midgard.admin.user');

        $data = $this->run_handler('net.nehmer.static', '__mfa/asgard_midgard.admin.user/password/');
        $this->assertEquals('user_passwords', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }
}
