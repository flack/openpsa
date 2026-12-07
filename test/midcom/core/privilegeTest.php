<?php
/**
 * @package openpsa.test
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace test\midcom\core;

use openpsa_testcase;
use midcom;
use midcom_db_person;
use org_openpsa_projects_project;
use midcom_core_privilege;
use midcom_connection;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * OpenPSA testcase
 *
 * @package openpsa.test
 */
class privilegeTest extends openpsa_testcase
{
    #[DataProvider('providerStoreArray')]
    public function testStoreArray($input, $output)
    {
        midcom::get()->auth->request_sudo('midcom.core');

        $person = $this->create_object(midcom_db_person::class);
        $project = $this->create_object(org_openpsa_projects_project::class);
        $input['assignee'] = 'user:' . $person->guid;
        $input['objectguid'] = $project->guid;

        $privilege = new midcom_core_privilege($input);
        $stat = $privilege->store();

        $this->assertEquals($output['stat'], $stat, midcom_connection::get_error_string());

        foreach ($output as $field => $value) {
            if ($field == 'stat') {
                continue;
            }
            $this->assertEquals($value, $privilege->$field, 'Difference in field ' . $field);
        }

        $stat = $privilege->drop();
        $this->assertTrue($stat);

        midcom::get()->auth->drop_sudo();
    }

    public function testStore_existing_changed_value()
    {
        midcom::get()->auth->request_sudo('midcom.core');

        $person = $this->create_object(midcom_db_person::class);
        $project = $this->create_object(org_openpsa_projects_project::class);
        $assignee = 'user:' . $person->guid;

        $this->assertTrue($project->set_privilege('midgard:read', $assignee, MIDCOM_PRIVILEGE_ALLOW));
        $this->assertTrue($project->set_privilege('midgard:read', $assignee, MIDCOM_PRIVILEGE_DENY));

        $privilege = midcom_core_privilege::get_privilege($project, 'midgard:read', $assignee);
        $this->assertEquals(MIDCOM_PRIVILEGE_DENY, $privilege->value);

        $this->assertTrue($privilege->drop());
        midcom::get()->auth->drop_sudo();
    }

    public function testSerialize_drops_objects()
    {
        midcom::get()->auth->request_sudo('midcom.core');

        $person = $this->create_object(midcom_db_person::class);
        $project = $this->create_object(org_openpsa_projects_project::class);
        $assignee = 'user:' . $person->guid;

        $this->assertTrue($project->set_privilege('midgard:read', $assignee, MIDCOM_PRIVILEGE_DENY));
        // loaded via QB, so it holds the DB object
        $privilege = midcom_core_privilege::get_privilege($project, 'midgard:read', $assignee);

        $serialized = serialize($privilege);
        $this->assertStringNotContainsString('midcom_core_privilege_db', $serialized);

        $copy = unserialize($serialized);
        foreach (['guid', 'objectguid', 'privilegename', 'assignee', 'classname', 'value'] as $field) {
            $this->assertEquals($privilege->$field, $copy->$field, 'Difference in field ' . $field);
        }

        // the copy reloads its DB object on demand
        $this->assertTrue($copy->drop());
        $privilege = midcom_core_privilege::get_privilege($project, 'midgard:read', $assignee);
        $this->assertEquals(MIDCOM_PRIVILEGE_INHERIT, $privilege->value);

        midcom::get()->auth->drop_sudo();
    }

    public static function providerStoreArray()
    {
        return [
            1 => [
                'input' => [
                    'privilegename' => 'midgard:read',
                    'value' => MIDCOM_PRIVILEGE_ALLOW,
                ],
                'output' => [
                    'stat' => true,
                    'privilegename' => 'midgard:read'
                ]
            ]
        ];
    }
}
