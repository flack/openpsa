<?php
/**
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace midcom\datamanager\test;

use openpsa_testcase;
use midcom;
use midcom_error;
use midcom\datamanager\extension\type\autocompleteType;
use Symfony\Component\Form\FormConfigInterface;

class autocompleteTypeTest extends openpsa_testcase
{
    private function get_config(array $options = []) : FormConfigInterface
    {
        return midcom::get()->getContainer()->get('form.factory')->create(autocompleteType::class, null, $options)->getConfig();
    }

    public function test_clever_class()
    {
        $config = $this->get_config([
            'widget_config' => [
                'clever_class' => 'contact',
                'titlefield' => 'email'
            ]
        ]);
        $widget_config = $config->getOption('widget_config');
        // from the preset
        $this->assertSame('midcom_db_person', $widget_config['class']);
        $this->assertSame(['firstname', 'lastname', 'username'], $widget_config['searchfields']);
        // explicit value wins over the preset
        $this->assertSame('email', $widget_config['titlefield']);
        // default
        $this->assertSame(2, $widget_config['min_chars']);
    }

    public function test_invalid_clever_class()
    {
        $this->expectException(midcom_error::class);
        $this->get_config([
            'widget_config' => ['clever_class' => 'nonexistent']
        ]);
    }

    public function test_constraints_fallback()
    {
        $constraints = [['field' => 'id', 'op' => '>', 'value' => 0]];
        $config = $this->get_config([
            'widget_config' => ['constraints' => $constraints]
        ]);
        $this->assertSame($constraints, $config->getOption('type_config')['constraints']);

        $own = [['field' => 'id', 'op' => '<', 'value' => 5]];
        $config = $this->get_config([
            'widget_config' => ['constraints' => $constraints],
            'type_config' => ['constraints' => $own]
        ]);
        $this->assertSame($own, $config->getOption('type_config')['constraints']);
    }
}
