<?php
/**
 * @package openpsa.test
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace test\midgard\admin\user\handler;

use openpsa_testcase;
use midcom;
use midcom_db_person;
use midcom_db_group;
use midcom_db_member;
use midgard_user;
use midgard_query_builder;
use midcom_core_account;

/**
 * OpenPSA testcase
 *
 * @package openpsa.test
 */
class listTest extends openpsa_testcase
{
    public function testHandler_list()
    {
        midcom::get()->auth->request_sudo('midgard.admin.user');

        $data = $this->run_handler('net.nehmer.static', '__mfa/asgard_midgard.admin.user/');
        $this->assertEquals('user_list', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_list_search()
    {
        $person = $this->create_object(midcom_db_person::class, [
            'lastname' => uniqid()
        ]);
        $group = $this->create_object(midcom_db_group::class);
        $this->create_object(midcom_db_member::class, [
            'gid' => $group->id,
            'uid' => $person->id
        ]);
        midcom::get()->auth->request_sudo('midgard.admin.user');
        $_GET['midgard_admin_user_search'] = $person->lastname;

        $data = $this->run_handler('net.nehmer.static', '__mfa/asgard_midgard.admin.user/');
        $this->assertEquals('user_list', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_list_search_orphaned_accounts()
    {
        $prefix = uniqid('orphan');
        $person = $this->create_user();
        $account = new \midcom_core_account($person);
        $account->set_username($prefix . '-with-person');
        midcom::get()->auth->request_sudo('midgard.admin.user');
        $this->assertTrue($account->save());

        $users = [];
        foreach (['-no-person' => '', '-deleted-person' => 'f6b665f1984503790ed91f39b11b5392'] as $suffix => $person_guid) {
            $user = new midgard_user;
            $user->login = $prefix . $suffix;
            $user->authtype = midcom::get()->config->get('auth_type');
            $user->person = $person_guid;
            $this->assertTrue($user->create());
            $users[] = $user;
        }

        $_GET['midgard_admin_user_search'] = $prefix;
        $data = $this->run_handler('net.nehmer.static', '__mfa/asgard_midgard.admin.user/');
        $this->assertEquals('user_list', $data['handler_id']);
        $this->assertEqualsCanonicalizing([$users[0]->guid => $prefix . '-no-person', $users[1]->guid => $prefix . '-deleted-person'], array_column($data['orphaned_accounts'], 'login', 'guid'));

        // only orphaned accounts match
        $_GET['midgard_admin_user_search'] = $prefix . '-no';
        $data = $this->run_handler('net.nehmer.static', '__mfa/asgard_midgard.admin.user/');
        $this->assertSame([], $data['persons']);
        $this->assertSame([$users[0]->guid => $prefix . '-no-person'], array_column($data['orphaned_accounts'], 'login', 'guid'));

        foreach ($users as $user) {
            $user->delete();
        }
        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_list_search_deleted_person()
    {
        $login = uniqid('deleted');
        $person = $this->create_object(midcom_db_person::class);
        $account = new midcom_core_account($person);
        $account->set_username($login);
        midcom::get()->auth->request_sudo('midgard.admin.user');
        $this->assertTrue($account->save());

        $_GET['midgard_admin_user_search'] = $login;
        $data = $this->run_handler('net.nehmer.static', '__mfa/asgard_midgard.admin.user/');
        $this->assertSame([], $data['orphaned_accounts']);

        $this->assertTrue($person->delete());
        $data = $this->run_handler('net.nehmer.static', '__mfa/asgard_midgard.admin.user/');
        $this->assertSame([$account->get_guid() => $login], array_column($data['orphaned_accounts'], 'login', 'guid'));

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_password_email()
    {
        midcom::get()->auth->request_sudo('midgard.admin.user');

        $data = $this->run_handler('net.nehmer.static', '__mfa/asgard_midgard.admin.user/password/email/');
        $this->assertEquals('user_password_email', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_batch_groupadd()
    {
        midcom::get()->auth->request_sudo('midgard.admin.user');
        $person = $this->create_user();
        $_POST = [
            'midgard_admin_user' => [$person->guid]
        ];
        $url = $this->run_relocate_handler('net.nehmer.static', '__mfa/asgard_midgard.admin.user/batch/groupadd/');
        $this->assertEquals('__mfa/asgard_midgard.admin.user/', $url);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_batch_passwords()
    {
        midcom::get()->auth->request_sudo('midgard.admin.user');
        $person = $this->create_user();
        $_POST = [
            'midgard_admin_user' => [$person->guid]
        ];
        $url = $this->run_relocate_handler('net.nehmer.static', '__mfa/asgard_midgard.admin.user/batch/passwords/');
        $this->assertEquals('__mfa/asgard_midgard.admin.user/', $url);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_batch_removeaccount()
    {
        midcom::get()->auth->request_sudo('midgard.admin.user');
        $person = $this->create_user();
        $_POST = [
            'midgard_admin_user' => [$person->guid]
        ];
        $url = $this->run_relocate_handler('net.nehmer.static', '__mfa/asgard_midgard.admin.user/batch/removeaccount/');
        $this->assertEquals('__mfa/asgard_midgard.admin.user/', $url);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_batch_removeaccount_orphaned()
    {
        $orphan = new midgard_user;
        $orphan->login = uniqid('orphan');
        $orphan->authtype = midcom::get()->config->get('auth_type');
        midcom::get()->auth->request_sudo('midgard.admin.user');
        $this->assertTrue($orphan->create());

        $_POST = [
            'midgard_admin_user_orphaned' => [$orphan->guid]
        ];
        $url = $this->run_relocate_handler('net.nehmer.static', '__mfa/asgard_midgard.admin.user/batch/removeaccount/');
        $this->assertEquals('__mfa/asgard_midgard.admin.user/', $url);
        $this->assertFalse($this->account_exists($orphan->guid));

        midcom::get()->auth->drop_sudo();
    }

    private function account_exists(string $guid) : bool
    {
        $qb = new midgard_query_builder('midgard_user');
        $qb->add_constraint('guid', '=', $guid);
        return $qb->count() > 0;
    }

    public function testHandler_batch_removeaccount_ignores_account_with_person()
    {
        midcom::get()->auth->request_sudo('midgard.admin.user');
        $person = $this->create_user();
        $account_guid = (new midcom_core_account($person))->get_guid();

        $_POST = [
            // basically, we put the guid into the wrong array here
            'midgard_admin_user_orphaned' => [$account_guid]
        ];
        $url = $this->run_relocate_handler('net.nehmer.static', '__mfa/asgard_midgard.admin.user/batch/removeaccount/');
        $this->assertEquals('__mfa/asgard_midgard.admin.user/', $url);
        $this->assertTrue($this->account_exists($account_guid));

        midcom::get()->auth->drop_sudo();
    }
}
