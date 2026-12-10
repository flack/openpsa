<?php
/**
 * @package openpsa.test
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace test\midcom;

use PHPUnit\Framework\TestCase;
use Monolog\Level;
use Monolog\Logger;
use Monolog\Handler\TestHandler;
use midcom_error_notfound;
use midcom_debug;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * OpenPSA testcase
 *
 * @package openpsa.test
 */
class debugTest extends TestCase
{
    public function test_log()
    {
        $handler = new TestHandler();
        $debug = new midcom_debug(new Logger('test', [$handler]));

        $debug->log(' test message ', MIDCOM_LOG_WARN);
        $debug->print_r('dump', ['key' => 'value']);
        $debug->print_function_stack('stack', MIDCOM_LOG_ERROR);
        $line_stack = __LINE__ - 1;

        $records = $handler->getRecords();
        $this->assertCount(3, $records);

        $this->assertSame('test message', $records[0]->message);
        $this->assertSame(Level::Warning, $records[0]->level);

        $this->assertStringStartsWith('dump ', $records[1]->message);
        $this->assertStringContainsString('"key" => "value"', $records[1]->message);
        $this->assertSame(Level::Debug, $records[1]->level);

        $this->assertStringStartsWith("stack\n1: " . __FILE__ . ':' . $line_stack . " midcom_debug::print_function_stack\n2: ", $records[2]->message);
        $this->assertStringContainsString(__CLASS__ . '::' . __FUNCTION__, $records[2]->message);
        $this->assertSame(Level::Error, $records[2]->level);
    }

    public function test_log_caller()
    {
        $handler = new TestHandler();
        $debug = new midcom_debug(new Logger('test', [$handler]));

        $debug->log('log');
        $line_log = __LINE__ - 1;
        $debug->print_r('print_r', 'var');
        $line_print_r = __LINE__ - 1;
        $debug->print_function_stack('stack');
        $line_stack = __LINE__ - 1;

        $records = $handler->getRecords();
        $this->assertCount(3, $records);
        $this->assertSame(__FILE__ . ':' . $line_log, $records[0]->extra['caller']);
        $this->assertSame(__FILE__ . ':' . $line_print_r, $records[1]->extra['caller']);
        $this->assertSame(__FILE__ . ':' . $line_stack, $records[2]->extra['caller']);
    }

    public function test_error_log_caller()
    {
        $handler = new TestHandler();
        $logger = (new \ReflectionProperty(midcom_debug::class, 'logger'))->getValue(\midcom::get()->debug);
        $logger->pushHandler($handler);
        try {
            (new midcom_error_notfound('test'))->log();
            $line = __LINE__ - 1;
        } finally {
            $logger->popHandler();
        }

        $this->assertSame(__FILE__ . ':' . $line, $handler->getRecords()[0]->extra['caller']);
    }

    public function test_log_below_threshold()
    {
        $handler = new TestHandler(Level::Warning);
        $debug = new midcom_debug(new Logger('test', [$handler]));

        $variable = new class {
            public int $dumped = 0;

            public function __debugInfo() : array
            {
                $this->dumped++;
                return [];
            }
        };

        $debug->log('log', MIDCOM_LOG_INFO);
        $debug->print_r('print_r', $variable);
        $debug->print_function_stack('stack');
        $debug->log('warning', MIDCOM_LOG_WARN);

        $records = $handler->getRecords();
        $this->assertCount(1, $records);
        $this->assertSame('warning', $records[0]->message);
        $this->assertSame(0, $variable->dumped);

        // make sure the check above would catch the dump
        $debug->print_r('print_r', $variable, MIDCOM_LOG_WARN);
        $this->assertSame(1, $variable->dumped);
    }

    public function test_print_function_stack_shortcut()
    {
        $handler = new TestHandler();
        $logger = (new \ReflectionProperty(midcom_debug::class, 'logger'))->getValue(\midcom::get()->debug);
        $logger->pushHandler($handler);
        try {
            debug_print_function_stack('stack');
            $line = __LINE__ - 1;
        } finally {
            $logger->popHandler();
        }

        $message = $handler->getRecords()[0]->message;
        $this->assertStringStartsWith("stack\n1: " . __FILE__ . ':' . $line . " debug_print_function_stack\n2: ", $message);
    }

    #[DataProvider('provider_get_caller')]
    public function test_get_caller(array $bt, string $expected)
    {
        $debug = new midcom_debug(new Logger('test'));
        $this->assertSame($expected, $debug->get_caller($bt));
    }

    public static function provider_get_caller() : array
    {
        return [
            // midcom_error::log in handler
            1 => [
                [[
                    'file' => 'lib/midcom/error.php',
                    'line' => 25,
                    'function' => 'log',
                    'class' => 'midcom_debug',
                    'type' => '->'
                ], [
                    'file' => 'lib/org/openpsa/expenses/handler/index.php',
                    'line' => 47,
                    'function' => 'log',
                    'class' => 'midcom_error',
                    'type' => '->'
                ], [
                    'file' => 'vendor/symfony/http-kernel/HttpKernel.php',
                    'line' => 157,
                    'function' => '_handler_index',
                    'class' => 'org_openpsa_expenses_handler_index',
                    'type' => '->'
                ], [
                    'file' => 'vendor/symfony/http-kernel/HttpKernel.php',
                    'line' => 79,
                    'function' => 'handleRaw',
                    'class' => 'Symfony\\Component\\HttpKernel\\HttpKernel',
                    'type' => '->'
                ]],
                'lib/org/openpsa/expenses/handler/index.php:47'
            ],
            // debug_add in style
            2 => [
                [[
                    'file' => 'lib/compat/ragnaroek.php',
                    'line' => 37,
                    'function' => 'log',
                    'class' => 'midcom_debug',
                    'type' => '->'
                ], [
                    'file' => 'lib/midcom/helper/style.php(138) : eval()\'d code',
                    'line' => 3,
                    'function' => 'debug_add',
                ], [
                    'file' => '/home/flack/git/openpsa/lib/midcom/helper/style.php',
                    'line' => 138,
                    'function' => 'eval'
                ], [
                    'file' => '/home/flack/git/openpsa/lib/midcom/helper/style.php',
                    'line' => 111,
                    'function' => 'render',
                    'class' => 'midcom_helper_style', 'type' => '->'
                ], [
                    'file' => '/home/flack/git/openpsa/lib/compat/ragnaroek.php',
                    'line' => 25,
                    'function' => 'show',
                    'class' => 'midcom_helper_style',
                    'type' => '->'
                ]],
                'lib/midcom/helper/style.php(138) : eval()\'d code:3'
            ],
            // debug_print_r in handler
            3 => [
                [[
                    'file' => 'lib/midcom/debug.php',
                    'line' => 120,
                    'function' => 'log',
                    'class' => 'midcom_debug',
                    'type' => '->'
                ], [
                    'file' => 'lib/compat/ragnaroek.php',
                    'line' => 45,
                    'function' => 'print_r',
                    'class' => 'midcom_debug',
                    'type' => '->',
                ], [
                    'file' => 'lib/org/openpsa/expenses/handler/index.php',
                    'line' => 47,
                    'function' => 'debug_print_r',
                ], [
                    'file' => 'vendor/symfony/http-kernel/HttpKernel.php',
                    'line' => 157,
                    'function' => '_handler_index',
                    'class' => 'org_openpsa_expenses_handler_index',
                    'type' => '->',
                ], [
                    'file' => 'symfony/http-kernel/HttpKernel.php',
                    'line' => 79,
                    'function' => 'handleRaw',
                    'class' => 'Symfony\\Component\\HttpKernel\\HttpKernel',
                    'type' => '->',
                ]],
                'lib/org/openpsa/expenses/handler/index.php:47'
            ],
            // direct call to midcom_debug::log() in handler
            4 => [
                [[
                    'file' => 'lib/org/openpsa/expenses/handler/index.php',
                    'line' => 47,
                    'function' => 'log',
                    'class' => 'midcom_debug',
                    'type' => '->'
                ], [
                    'file' => 'vendor/symfony/http-kernel/HttpKernel.php',
                    'line' => 157,
                    'function' => '_handler_index',
                    'class' => 'org_openpsa_expenses_handler_index',
                    'type' => '->'
                ]],
                'lib/org/openpsa/expenses/handler/index.php:47'
            ],
            // midcom_debug::log_php_error() in DBA class
            5 => [
                [[
                    'file' => 'lib/midcom/debug.php',
                    'line' => 75,
                    'function' => 'log',
                    'class' => 'midcom_debug',
                    'type' => '->'
                ], [
                    'file' => 'lib/midcom/db/attachment.php',
                    'line' => 74,
                    'function' => 'log_php_error',
                    'class' => 'midcom_debug',
                    'type' => '->'
                ], [
                    'file' => 'lib/midcom/db/attachment.php',
                    'line' => 98,
                    'function' => 'open',
                    'class' => 'midcom_db_attachment',
                    'type' => '->'
                ]],
                'lib/midcom/db/attachment.php:74'
            ]
        ];
    }
}
