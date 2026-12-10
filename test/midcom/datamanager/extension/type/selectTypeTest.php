<?php
/**
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace midcom\datamanager\test;

use openpsa_testcase;
use midcom;
use midcom\datamanager\extension\type\selectType;
use Symfony\Component\Form\ChoiceList\View\ChoiceView;
use Symfony\Component\Form\FormInterface;

class selectTypeTest extends openpsa_testcase
{
    private function create_form(array $type_config, mixed $data = null) : FormInterface
    {
        return midcom::get()->getContainer()->get('form.factory')->create(selectType::class, $data, [
            'type_config' => $type_config
        ]);
    }

    private function get_choices(FormInterface $form) : array
    {
        return array_map(fn (ChoiceView $choice) => [$choice->value => $choice->label], $form->createView()->vars['choices']);
    }

    public function test_allow_multiple()
    {
        $factory = midcom::get()->getContainer()->get('form.factory');
        $config = $factory->create(selectType::class)->getConfig();
        $this->assertFalse($config->getOption('type_config')['allow_multiple']);
        $this->assertFalse($config->getOption('multiple'));

        $config = $factory->create(selectType::class, null, ['dm2_type' => 'mnrelation'])->getConfig();
        $this->assertTrue($config->getOption('type_config')['allow_multiple']);
        $this->assertTrue($config->getOption('multiple'));
    }

    public function test_options()
    {
        $form = $this->create_form([
            'options' => [
                1 => 'one',
                'two' => 'Two'
            ]
        ]);

        $this->assertSame([['1' => 'one'], ['two' => 'Two']], $this->get_choices($form));
    }

    public function test_option_callback()
    {
        $form = $this->create_form([
            'option_callback' => select_option_callback::class,
            'option_callback_arg' => 'prefix'
        ]);

        $this->assertSame([['a' => 'prefix A'], ['b' => 'prefix B']], $this->get_choices($form));
    }

    public function test_options_take_precedence()
    {
        $form = $this->create_form([
            'options' => ['x' => 'X'],
            'option_callback' => select_option_callback::class
        ]);

        $this->assertSame([['x' => 'X']], $this->get_choices($form));
    }

    public function test_submit()
    {
        $form = $this->create_form([
            'options' => [
                'a' => 'A',
                'b' => 'B'
            ]
        ], 'a');

        $this->assertSame('a', $form->createView()->vars['value']);

        $form->submit('b');
        $this->assertTrue($form->isSynchronized());
        $this->assertSame('b', $form->getData());

        $form = $this->create_form(['options' => ['a' => 'A']]);
        $form->submit('c');
        $this->assertFalse($form->isSynchronized());
    }
}

class select_option_callback
{
    public function __construct(private ?string $prefix)
    {
    }

    public function list_all() : array
    {
        return [
            'a' => $this->prefix . ' A',
            'b' => $this->prefix . ' B'
        ];
    }
}
