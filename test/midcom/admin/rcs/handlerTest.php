<?php
/**
 * @package openpsa.test
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace test\midcom\admin\rcs;

use openpsa_testcase;
use midcom;
use midcom_db_person;
use midcom_db_topic;

/**
 * OpenPSA testcase
 *
 * @package openpsa.test
 */
class handlerTest extends openpsa_testcase
{
    protected static midcom_db_person $_object;

    private static bool $rcs_enabled;

    public static function setUpBeforeClass() : void
    {
        self::$rcs_enabled = midcom::get()->config->get('midcom_services_rcs_enable');
        midcom::get()->config->set('midcom_services_rcs_enable', true);
        self::create_user(true);
        self::$_object = self::create_class_object(midcom_db_person::class, ['_use_rcs' => true]);
        self::$_object->update();
        self::$_object->lastname = 'test';
        self::$_object->update();
    }

    public function testHandler_history()
    {
        $object_without_history = self::create_class_object(midcom_db_topic::class, ['_use_rcs' => false]);

        midcom::get()->auth->request_sudo('midcom.admin.rcs');

        $data = $this->run_handler('net.nehmer.static', '__ais/rcs/' . self::$_object->guid . '/');
        $this->assertEquals('history', $data['handler_id']);

        $data = $this->run_handler('net.nehmer.static', '__ais/rcs/' . $object_without_history->guid . '/');
        $this->assertEquals('history', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_preview()
    {
        midcom::get()->auth->request_sudo('midcom.admin.rcs');

        $first = midcom::get()->rcs->load_backend(self::$_object)->get_history()->get_first()['revision'];
        $data = $this->run_handler('net.nehmer.static', '__ais/rcs/preview/' . self::$_object->guid . '/' . $first . '/');
        $this->assertEquals('preview', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_diff()
    {
        midcom::get()->auth->request_sudo('midcom.admin.rcs');

        $history = midcom::get()->rcs->load_backend(self::$_object)->get_history();
        $first = $history->get_first()['revision'];
        $last = $history->get_last()['revision'];
        $data = $this->run_handler('net.nehmer.static', '__ais/rcs/diff/' . self::$_object->guid . '/' . $first . '/' . $last . '/');
        $this->assertEquals('diff', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_restore()
    {
        midcom::get()->auth->request_sudo('midcom.admin.rcs');

        $first = midcom::get()->rcs->load_backend(self::$_object)->get_history()->get_first()['revision'];
        $this->run_relocate_handler('net.nehmer.static', '__ais/rcs/restore/' . self::$_object->guid . '/' . $first . '/');

        $restored = new midcom_db_person(self::$_object->guid);
        $this->assertNotEquals('test', $restored->lastname);

        midcom::get()->auth->drop_sudo();
    }

    public static function tearDownAfterClass() : void
    {
        parent::tearDownAfterClass();
        midcom::get()->config->set('midcom_services_rcs_enable', self::$rcs_enabled);
    }
}
