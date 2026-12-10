<?php
/**
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace midcom\datamanager\test;

use openpsa_testcase;
use midcom;
use midcom\datamanager\extension\type\photoType;
use Symfony\Component\Form\FormConfigInterface;

class photoTypeTest extends openpsa_testcase
{
    private function get_config(array $options = []) : FormConfigInterface
    {
        return midcom::get()->getContainer()->get('form.factory')->create(photoType::class, null, $options)->getConfig();
    }

    public function test_config()
    {
        $config = $this->get_config();
        $this->assertEquals([
            'map_action_elements' => false,
            'show_title' => false,
            'show_description' => false,
            'sortable' => false
        ], $config->getOption('widget_config'));
        $this->assertEquals([
            'do_not_save_archival' => false,
            'derived_images' => [],
            'filter_chain' => null
        ], $config->getOption('type_config'));
    }
}
