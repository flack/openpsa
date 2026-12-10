<?php
/**
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace midcom\datamanager\test;

use openpsa_testcase;
use midcom;
use midcom\datamanager\extension\type\jsdateType;
use Symfony\Component\Form\FormConfigInterface;

class jsdateTypeTest extends openpsa_testcase
{
    private function get_config(array $options = []) : FormConfigInterface
    {
        return midcom::get()->getContainer()->get('form.factory')->create(jsdateType::class, null, $options)->getConfig();
    }

    public function test_year_range()
    {
        $widget_config = $this->get_config()->getOption('widget_config');
        $this->assertSame(9999, $widget_config['maxyear']);
        $this->assertSame(0, $widget_config['minyear']);

        $config = $this->get_config([
            'type_config' => ['storage_type' => jsdateType::UNIXTIME]
        ]);
        $this->assertSame(2030, $config->getOption('widget_config')['maxyear']);
        $this->assertSame(1970, $config->getOption('widget_config')['minyear']);
    }
}
