<?php
/**
 * @package openpsa.test
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace test\org\openpsa\expenses\handler\hours;

use openpsa_testcase;
use midcom;
use org_openpsa_projects_task_dba;
use org_openpsa_projects_project;
use org_openpsa_expenses_hour_report_dba;
use org_openpsa_invoices_invoice_dba;

/**
 * OpenPSA testcase
 *
 * @package openpsa.test
 */
class listTest extends openpsa_testcase
{
    protected static org_openpsa_projects_project $project;

    protected static org_openpsa_projects_task_dba $_task;

    public static function setUpBeforeClass() : void
    {
        self::$project = self::create_class_object(org_openpsa_projects_project::class);
        self::$_task = self::create_class_object(org_openpsa_projects_task_dba::class, ['project' => self::$project->id]);
        self::create_class_object(org_openpsa_expenses_hour_report_dba::class, [
            'task' => self::$_task->id
        ]);
        self::create_user(true);
    }

    public function testHandler_list_hours_project()
    {
        midcom::get()->auth->request_sudo('org.openpsa.expenses');

        $data = $this->run_handler('org.openpsa.expenses', 'hours/project/' . self::$project->guid . '/');
        $this->assertEquals('list_hours_project', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_list_hours_task()
    {
        midcom::get()->auth->request_sudo('org.openpsa.expenses');

        $data = $this->run_handler('org.openpsa.expenses', 'hours/task/' . self::$_task->guid . '/');
        $this->assertEquals('list_hours_task', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_list_hours()
    {
        midcom::get()->auth->request_sudo('org.openpsa.expenses');

        $_GET = [
            'date' => [
                'from' => '2011-10-03',
                'to' => '2011-10-10'
            ]
        ];

        $data = $this->run_handler('org.openpsa.expenses', 'hours/');
        $this->assertEquals('list_hours', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_list_hours_invoice()
    {
        midcom::get()->auth->request_sudo('org.openpsa.expenses');

        $invoice = $this->create_object(org_openpsa_invoices_invoice_dba::class);

        $data = $this->run_handler('org.openpsa.expenses', 'hours/invoice/' . $invoice->guid . '/');
        $this->assertEquals('list_hours_invoice', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }
}
