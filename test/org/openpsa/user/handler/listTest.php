<?php
/**
 * @package openpsa.test
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace test\org\openpsa\user\handler;

use midcom_db_person;
use openpsa_testcase;
use midcom;
use midcom_db_group;

/**
 * OpenPSA testcase
 *
 * @package openpsa.test
 */
class listTest extends openpsa_testcase
{
    protected static midcom_db_person $_user;

    public static function setUpBeforeClass() : void
    {
        self::$_user = self::create_user(true);
    }

    public function test_handler_list()
    {
        midcom::get()->auth->request_sudo('org.openpsa.user');

        $data = $this->run_handler('org.openpsa.user');
        $this->assertEquals('user_list', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }

    public function test_handler_json()
    {
        midcom::get()->auth->request_sudo('org.openpsa.user');

        $data = $this->run_handler('org.openpsa.user', 'json/');
        $this->assertEquals('user_list_json', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }

    public function test_handler_json_members()
    {
        midcom::get()->auth->request_sudo('org.openpsa.user');

        $group = $this->create_object(midcom_db_group::class);

        $data = $this->run_handler('org.openpsa.user', 'json/members/' . $group->guid . '/');
        $this->assertEquals('user_list_json_members', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }
}
