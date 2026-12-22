<?php
/**
 * @package openpsa.test
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace test\midgard\admin\user\handler\group;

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
    protected static midcom_db_group $_group;

    public static function setUpBeforeClass() : void
    {
        self::$_group = self::create_class_object(midcom_db_group::class);
    }

    public function testHandler_list()
    {
        midcom::get()->auth->request_sudo('midgard.admin.user');

        $data = $this->run_handler('net.nehmer.static', '__mfa/asgard_midgard.admin.user/group/');
        $this->assertEquals('group_list', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_move()
    {
        midcom::get()->auth->request_sudo('midgard.admin.user');

        $data = $this->run_handler('net.nehmer.static', '__mfa/asgard_midgard.admin.user/group/move/' . self::$_group->guid . '/');
        $this->assertEquals('group_move', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_move_disabled_targets()
    {
        $parent = $this->create_object(midcom_db_group::class, ['official' => 'move parent']);
        $before = $this->create_object(midcom_db_group::class, ['owner' => $parent->id, 'official' => 'move a']);
        $group = $this->create_object(midcom_db_group::class, ['owner' => $parent->id, 'official' => 'move b']);
        $child = $this->create_object(midcom_db_group::class, ['owner' => $group->id, 'official' => 'move b child']);
        $grandchild = $this->create_object(midcom_db_group::class, ['owner' => $child->id, 'official' => 'move b grandchild']);
        $after = $this->create_object(midcom_db_group::class, ['owner' => $parent->id, 'official' => 'move c']);

        midcom::get()->auth->request_sudo('midgard.admin.user');
        $data = $this->run_handler('net.nehmer.static', '__mfa/asgard_midgard.admin.user/group/move/' . $group->guid . '/');
        $content = $data['__openpsa_testcase_response']->getContent();
        midcom::get()->auth->drop_sudo();

        foreach ([$group, $child, $grandchild] as $disabled) {
            $this->assertStringContainsString('disabled="disabled"', $this->get_radio($content, $disabled), $disabled->official);
        }
        foreach ([$parent, $before, $after] as $enabled) {
            $this->assertStringNotContainsString('disabled', $this->get_radio($content, $enabled), $enabled->official);
        }
        $this->assertStringContainsString('checked="checked"', $this->get_radio($content, $parent));
        $this->assertStringNotContainsString('checked', $this->get_radio($content, $before));
    }

    private function get_radio(string $content, midcom_db_group $group) : string
    {
        $this->assertSame(1, preg_match('/<input [^>]*id="midgard_admin_user_move_group_' . $group->guid . '"[^>]*>/', $content, $matches), $group->official . ' not found');
        return $matches[0];
    }
}
