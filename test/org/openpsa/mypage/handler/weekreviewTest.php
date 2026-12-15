<?php
/**
 * @package openpsa.test
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace test\org\openpsa\mypage\handler;

use openpsa_testcase;
use midcom;
use org_openpsa_calendar_event_dba;
use org_openpsa_calendar_event_member_dba;

/**
 * OpenPSA testcase
 *
 * @package openpsa.test
 */
class weekreviewTest extends openpsa_testcase
{
    public static function setUpBeforeClass() : void
    {
        self::create_user(true);
    }

    public function testHandler_weekreview()
    {
        $data = $this->run_handler('org.openpsa.mypage', 'weekreview/' . date('Y-m-d') . '/');
        $this->assertEquals('weekreview', $data['handler_id']);
    }

    public function testHandler_weekreview_cancelled()
    {
        $start = strtotime('today 10:00');
        $event = $this->create_object(org_openpsa_calendar_event_dba::class, [
            'start' => $start,
            'end' => $start + 3600,
            'title' => 'Cancelled event',
            'cancelled' => true
        ]);
        $this->create_object(org_openpsa_calendar_event_member_dba::class, [
            'eid' => $event->id,
            'uid' => midcom::get()->auth->user->get_storage()->id
        ]);

        $data = $this->run_handler('org.openpsa.mypage', 'weekreview/' . date('Y-m-d') . '/');
        $content = $data['__openpsa_testcase_response']->getContent();
        $this->assertMatchesRegularExpression('/<tr class="event (even|odd) cancelled">/', $content);
        $this->assertStringContainsString('Cancelled event</a> (Cancelled)', $content);
    }

    public function testHandler_weekreview_redirect()
    {
        $url = $this->run_relocate_handler('org.openpsa.mypage', 'weekreview/');
        $this->assertEquals('weekreview/' . date('Y-m-d') . '/', $url);
    }
}
