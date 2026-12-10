<?php
/**
 * @package openpsa.test
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace test\org\openpsa\calendar\handler;

use openpsa_testcase;
use midcom;
use org_openpsa_calendar_event_dba;

/**
 * OpenPSA testcase
 *
 * @package openpsa.test
 */
class adminTest extends openpsa_testcase
{
    public function testHandler_edit()
    {
        $this->create_user(true);
        midcom::get()->auth->request_sudo('org.openpsa.calendar');

        $event = $this->create_object(org_openpsa_calendar_event_dba::class, [
            'start' => time() - 60 * 60,
            'end' => time() + 60 * 60
        ]);

        $data = $this->run_handler('org.openpsa.calendar', 'event/edit/' . $event->guid . '/');
        $this->assertEquals('event_edit', $data['handler_id']);

        $formdata = [
            'start' => [
                'date' => '2009-10-11',
                'time' => '10:15'
            ],
            'end' => [
                'date' => '2009-10-11',
                'time' => '14:15',
            ]
        ];
        $this->set_dm_formdata($data['controller'], $formdata);
        $data = $this->run_handler('org.openpsa.calendar', 'event/edit/' . $event->guid . '/');
        $event->refresh();

        $this->assertEquals('event_edit', $data['handler_id']);
        $this->assertEquals('2009-10-11 10:15:01', date('Y-m-d h:i:s', $event->start));

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_delete()
    {
        $this->create_user(true);
        midcom::get()->auth->request_sudo('org.openpsa.calendar');

        $event = $this->create_object(org_openpsa_calendar_event_dba::class, [
            'start' => time() - 60 * 60,
            'end' => time() + 60 * 60
        ]);

        $data = $this->run_handler('org.openpsa.calendar', 'event/delete/' . $event->guid . '/');
        $this->assertEquals('event_delete', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_move()
    {
        $this->create_user(true);
        midcom::get()->auth->request_sudo('org.openpsa.calendar');

        $event = $this->create_object(org_openpsa_calendar_event_dba::class, [
            'start' => time() - 60 * 60,
            'end' => time() + 60 * 60
        ]);
        $start = $event->start + 7200;
        $end = $event->end + 7200;

        $this->set_post_data(['start' => $start]);

        $data = $this->run_handler('org.openpsa.calendar', 'event/move/' . $event->guid . '/');
        $this->assertEquals('event_move', $data['handler_id']);

        $event->refresh();
        $this->assertEquals($start, $event->start);
        $this->assertEquals($end, $event->end);

        midcom::get()->auth->drop_sudo();
    }
}
