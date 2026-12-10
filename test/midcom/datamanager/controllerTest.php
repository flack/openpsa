<?php
/**
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace midcom\datamanager\test;

use openpsa_testcase;
use PHPUnit\Framework\Attributes\DataProvider;
use midcom\datamanager\controller;
use midcom\datamanager\schemadb;
use midcom\datamanager\schema;
use midcom\datamanager\datamanager;
use Symfony\Component\HttpFoundation\Request;
use midcom_db_person;
use midcom_db_topic;

class controllerTest extends openpsa_testcase
{
    public function test_process_cancel()
    {
        $schemadb = new schemadb;
        $schemadb->add('default', new schema(['fields' => []]));
        $dm = new datamanager($schemadb);
        $controller = $dm->get_controller('test');

        $request = Request::create('/', 'POST', [
            'test' => [
                'form_toolbar' => ['cancel0' => '']
            ]
        ]);

        $result = $controller->handle($request);
        $this->assertSame(controller::CANCEL, $result);
    }

    public static function provider_skip_validation() : array
    {
        return [
            [controller::CANCEL],
            [controller::PREVIOUS],
        ];
    }

    #[DataProvider('provider_skip_validation')]
    public function test_process_skip_validation(string $operation)
    {
        $schemadb = new schemadb;
        $schemadb->add('default', new schema([
            'operations' => [$operation => ''],
            'fields' => [
                'dummy' => [
                    'widget' => 'text',
                    'type' => 'text',
                    'required' => true
                ]
            ]
        ]));
        $dm = new datamanager($schemadb);
        $controller = $dm->get_controller('test');

        $request = Request::create('/', 'POST', [
            'test' => [
                'dummy' => '',
                'form_toolbar' => [$operation . '0' => '']
            ]
        ]);

        $result = $controller->handle($request);
        $this->assertSame($operation, $result);
        $this->assertSame([], $controller->get_errors());
    }

    public function test_process_save()
    {
        $user = $this->create_user(true);
        $user->set_privilege('midgard:create', 'SELF');
        $schemadb = new schemadb;
        $schemadb->add('default', new schema(['fields' => []]));
        $dm = new datamanager($schemadb);

        $object = new midcom_db_person;

        $controller = $dm
            ->set_storage($object)
            ->get_controller('test');

        $request = Request::create('/', 'POST', [
            'test' => [
                'form_toolbar' => ['save0' => '']
            ]
        ]);

        $result = $controller->handle($request);

        $this->register_object($object);

        $this->assertSame(controller::SAVE, $result);
        $this->assertNotEmpty($object->id);
    }

    public function test_process_save_urlname_catenate()
    {
        $user = $this->create_user(true);
        $user->set_privilege('midgard:create', 'SELF');

        $parent = $this->create_object(midcom_db_topic::class, [
            'name' => uniqid('parent')
        ]);
        $this->create_object(midcom_db_topic::class, [
            'name' => 'existing',
            'up' => $parent->id
        ]);

        $schemadb = new schemadb;
        $schemadb->add('default', new schema(['fields' => [
            'name' => [
                'storage' => 'name',
                'type' => 'urlname',
                'widget' => 'text',
                'type_config' => ['allow_catenate' => true],
            ]
        ]]));
        $dm = new datamanager($schemadb);

        $object = new midcom_db_topic;
        $object->up = $parent->id;

        $controller = $dm
            ->set_storage($object)
            ->get_controller('test');

        $request = Request::create('/', 'POST', [
            'test' => [
                'name' => 'existing',
                'form_toolbar' => ['save0' => '']
            ]
        ]);

        $result = $controller->handle($request);

        $this->register_object($object);

        $this->assertSame(controller::SAVE, $result);
        $this->assertEquals('existing-002', $object->name);
    }

    public function test_validation_error()
    {
        $schemadb = new schemadb;
        $schemadb->add('default', new schema([
            'validation' => [['callback' => function() {
                return ['dummy' => 'failed'];
            }]],
            'fields' => [
                'dummy' => [
                    'widget' => 'text',
                    'type' => 'text'
                ]
            ]
        ]));
        $dm = new datamanager($schemadb);

        $controller = $dm->get_controller('test');

        $request = Request::create('/', 'POST', [
            'test' => [
                'form_toolbar' => ['save0' => '']
            ]
        ]);

        $result = $controller->handle($request);

        $this->assertSame(controller::EDIT, $result);
        $this->assertEquals(['dummy' => 'failed'], $controller->get_errors());
    }
}
