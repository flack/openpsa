<?php
/**
 * @package openpsa.test
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace test\org\openpsa\calendar;

use openpsa_testcase;
use midcom;
use org_openpsa_calendar_event_dba;
use org_openpsa_calendar_interface;
use midcom_connection;
use org_openpsa_calendar_conflictmanager;
use org_openpsa_calendar_event_member_dba;
use org_openpsa_mail_backend_unittest;

/**
 * OpenPSA testcase
 *
 * @package openpsa.test
 */
class eventTest extends openpsa_testcase
{
    public function test_cancelled()
    {
        $user = $this->create_user();
        $user->email = 'event-' . $user->id . '-' . uniqid() . '@openpsa.test';
        $this->sudo($user->update(...));
        $start = strtotime('tomorrow 10:00');
        $event = $this->create_object(org_openpsa_calendar_event_dba::class, [
            'start' => $start,
            'end' => $start + 3600,
            'title' => 'Single',
            'busy' => true
        ]);
        $this->create_object(org_openpsa_calendar_event_member_dba::class, [
            'eid' => $event->id,
            'uid' => $user->id
        ]);
        $free = org_openpsa_calendar_event_member_dba::find_free_times(3600, $user, $start - 3600, $start + 7200);
        org_openpsa_mail_backend_unittest::flush();

        $other = new org_openpsa_calendar_event_dba;
        $other->start = $start + 1800;
        $other->end = $start + 5400;
        $other->busy = true;
        $other->participants = [$user->id => true];
        $this->assertFalse((new org_openpsa_calendar_conflictmanager($other))->run());

        $event = new org_openpsa_calendar_event_dba($event->id);
        $event->cancelled = true;
        $this->assertTrue($this->sudo($event->update(...)));
        $mails = org_openpsa_mail_backend_unittest::flush();
        $this->assertCount(1, $mails);
        $this->assertStringContainsString('was cancelled', $mails[0]['headers']['Subject']);

        // Cancelled events don't block anyone, and don't take up time
        $this->assertTrue((new org_openpsa_calendar_conflictmanager($other))->run());
        $this->assertNotEquals($free, org_openpsa_calendar_event_member_dba::find_free_times(3600, $user, $start - 3600, $start + 7200));

        // Restoring it is an update
        $event->cancelled = false;
        $this->assertTrue($this->sudo($event->update(...)));
        $mails = org_openpsa_mail_backend_unittest::flush();
        $this->assertCount(1, $mails);
        $this->assertStringContainsString('was updated', $mails[0]['headers']['Subject']);
    }

    public function testCRUD()
    {
        midcom::get()->auth->request_sudo('org.openpsa.calendar');

        $event = new org_openpsa_calendar_event_dba();
        $event->_use_rcs = false;

        $stat = $event->create();
        $this->assertFalse($stat);
        $this->register_object($event);

        $root_event = org_openpsa_calendar_interface::find_root_event();
        $this->assertEquals($root_event->id, $event->up);

        $start = $this->_mktime(time() - (60 * 60));
        $event->start = $start;

        $stat = $event->create();
        $this->assertFalse($stat);

        $end = $this->_mktime(time() + (60 * 60));
        $event->end = $end;

        $stat = $event->create();
        $this->assertTrue($stat);

        $this->assertEquals($start + 1, $event->start);
        $this->assertEquals($end, $event->end);

        $stat = $event->update();
        $this->assertTrue($stat);

        $stat = $event->delete();
        $this->assertTrue($stat, midcom_connection::get_error_string());

        midcom::get()->auth->drop_sudo();
    }

    private function _mktime($timestamp)
    {
        return mktime(date('G', $timestamp),
                                date('i', $timestamp),
                                0,
                                date('n', $timestamp),
                                date('j', $timestamp),
                                date('Y', $timestamp));
    }
}
