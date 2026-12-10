<?php
/**
 * @package openpsa.test
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace test\org\openpsa\contacts\handler\group;

use midcom_db_person;
use openpsa_testcase;
use midcom;
use org_openpsa_contacts_group_dba;
use midcom_db_member;

/**
 * OpenPSA testcase
 *
 * @package openpsa.test
 */
class actionTest extends openpsa_testcase
{
    protected static midcom_db_person $_person;
    protected static org_openpsa_contacts_group_dba $_group;

    public static function setUpBeforeClass() : void
    {
        self::$_person = self::create_user(true);
        self::$_group = self::create_class_object(org_openpsa_contacts_group_dba::class);
    }

    public function testHandler_members()
    {
        midcom::get()->auth->request_sudo('org.openpsa.contacts');

        $data = $this->run_handler('org.openpsa.contacts', 'group/members/' . self::$_group->guid . '/');
        $this->assertEquals('group_members', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_subgroups()
    {
        midcom::get()->auth->request_sudo('org.openpsa.contacts');

        $data = $this->run_handler('org.openpsa.contacts', 'group/subgroups/' . self::$_group->guid . '/');
        $this->assertEquals('group_subgroups', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_update_member_title()
    {
        midcom::get()->auth->request_sudo('org.openpsa.contacts');

        $member = $this->create_object(midcom_db_member::class, [
            'uid' => self::$_person->id,
            'gid' => self::$_group->id
        ]);

        $this->set_post_data([
            'guid' => $member->guid,
            'title' => 'test'
        ]);

        $data = $this->run_handler('org.openpsa.contacts', 'group/update_member_title/' . self::$_group->guid . '/');
        $this->assertEquals('group_update_member_title', $data['handler_id']);
        $this->assertTrue(json_decode($data['__openpsa_testcase_response']->getContent())->status);

        $member->refresh();
        $this->assertEquals('test', $member->extra);

        midcom::get()->auth->drop_sudo();
    }
}
