<?php
/**
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace midcom\datamanager\test;

use openpsa_testcase;
use midcom;
use midcom\datamanager\extension\type\codemirrorType;
use Symfony\Component\Form\FormConfigInterface;

class codemirrorTypeTest extends openpsa_testcase
{
    private function get_config(array $options = []) : FormConfigInterface
    {
        return midcom::get()->getContainer()->get('form.factory')->create(codemirrorType::class, null, $options)->getConfig();
    }

    public function test_config()
    {
        $config = $this->get_config();
        $this->assertSame('code', $config->getOption('type_config')['output_mode']);
        $this->assertEquals([
            'enabled' => true,
            'language' => 'php',
            'height' => 6,
            'width' => 50
        ], $config->getOption('widget_config'));
    }
}
