<?php
/**
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace midcom\datamanager\test;

use openpsa_testcase;
use midcom;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormConfigInterface;

class textareaExtensionTest extends openpsa_testcase
{
    private function get_config(array $options = []) : FormConfigInterface
    {
        return midcom::get()->getContainer()->get('form.factory')->create(TextareaType::class, null, $options)->getConfig();
    }

    public function test_widget_config()
    {
        $config = $this->get_config([
            'widget_config' => [
                'height' => 10,
                'unknown' => 'x'
            ]
        ]);
        // unknown keys are dropped
        $this->assertEquals(['height' => 10, 'width' => 50], $config->getOption('widget_config'));
    }

    public function test_type_config()
    {
        $config = $this->get_config([
            'type_config' => ['maxlength' => 5]
        ]);
        $type_config = $config->getOption('type_config');
        // from textExtension
        $this->assertSame(5, $type_config['maxlength']);
        $this->assertFalse($type_config['purify']);
        // from textareaExtension
        $this->assertSame('html', $type_config['output_mode']);
    }
}
