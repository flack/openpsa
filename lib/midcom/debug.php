<?php
/**
 * @package midcom
 * @author The Midgard Project, http://www.midgard-project.org
 * @copyright The Midgard Project, http://www.midgard-project.org
 * @license http://www.gnu.org/licenses/lgpl.html GNU Lesser General Public License
 */

use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\TerminateEvent;

/**
 * This is a debugger class.
 *
 * Helps in debugging your code. It lets you decide which messages are logged into the
 * logfile by setting loglevels for the debugger and for each message.
 *
 * There are five loglevel constants you can use when setting the loglevel or when
 * logging messages:
 *
 * - MIDCOM_LOG_DEBUG
 * - MIDCOM_LOG_INFO
 * - MIDCOM_LOG_WARN
 * - MIDCOM_LOG_ERROR
 * - MIDCOM_LOG_CRIT
 *
 * @package midcom
 */
class midcom_debug
{
    private Logger $logger;

    /**
     * Standard constructor
     */
    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
    }

    public function on_request(RequestEvent $event)
    {
        if ($event->isMainRequest()) {
            $this->log("Start of MidCOM run " . $event->getRequest()->server->get('REQUEST_URI', ''));
        }
    }

    public function on_terminate(TerminateEvent $event)
    {
        $this->log("End of MidCOM run: " . $event->getRequest()->server->get('REQUEST_URI'));
    }

    /**
     * Converts MidCOM log levels to Monolog
     */
    public static function convert_level(int $level) : int
    {
        $level_map = [
            MIDCOM_LOG_DEBUG => Level::Debug->value,
            MIDCOM_LOG_INFO  => Level::Info->value,
            MIDCOM_LOG_WARN  => Level::Warning->value,
            MIDCOM_LOG_ERROR => Level::Error->value,
            MIDCOM_LOG_CRIT  => Level::Critical->value
        ];
        return $level_map[$level] ?? $level;
    }

    public function log_php_error(int $loglevel)
    {
        $error = error_get_last();
        if (!empty($error['message'])) {
            $this->log('Last PHP error was: ' . $error['message'], $loglevel);
        }
    }

    /**
     * Log a message
     *
     * All work beyond the plain message is done in processors, which Monolog only runs
     * for records that are actually logged
     */
    public function log(string $message, int $loglevel = MIDCOM_LOG_DEBUG)
    {
        $this->logger->pushProcessor(function(LogRecord $record) {
            $record->extra['caller'] = $this->get_caller($this->get_backtrace());
            return $record;
        });
        $this->logger->addRecord(self::convert_level($loglevel), trim($message));
        $this->logger->popProcessor();
    }

    /**
     * Returns the backtrace starting at the frame that called Logger::addRecord(),
     * i.e. without the frames inside Monolog. Only usable from inside a processor
     */
    private function get_backtrace() : array
    {
        $bt = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
        while ($frame = array_shift($bt)) {
            if (($frame['class'] ?? null) === Logger::class && $frame['function'] === 'addRecord') {
                break;
            }
        }
        return $bt;
    }

    /**
     * Finds the location the logging system was called from, i.e. the call site
     * of the outermost debug frame (midcom_debug method, debug_* shortcut, midcom_error::log)
     *
     * @internal
     */
    public function get_caller(array $bt) : string
    {
        $caller = $this->strip_debug_frames($bt)[0];
        return ($caller['file'] ?? '') . ':' . ($caller['line'] ?? '');
    }

    /**
     * Removes the frames inside the debug system, except for the outermost one,
     * which holds the location the debug system was called from
     */
    private function strip_debug_frames(array $bt) : array
    {
        $i = 0;
        while ($frame = $bt[$i + 1] ?? null) {
            $is_debug = isset($frame['class'])
                ? $frame['class'] === midcom_debug::class
                    || (   $frame['function'] === 'log'
                        && is_a($frame['class'], midcom_error::class, true))
                : in_array($frame['function'], ['debug_add', 'debug_print_r', 'debug_print_function_stack']);

            if (!$is_debug) {
                break;
            }
            $i++;
        }
        return array_slice($bt, $i);
    }

    /**
     * Dump a variable
     */
    public function print_r(string $message, $variable, int $loglevel = MIDCOM_LOG_DEBUG)
    {
        $this->logger->pushProcessor(function(LogRecord $record) use ($variable) {
            $dump = (new CliDumper)->dump((new VarCloner)->cloneVar($variable), true);
            return $record->with(message: $record->message . ' ' . $dump);
        });
        $this->log($message, $loglevel);
        $this->logger->popProcessor();
    }

    /**
     * Dump stack trace
     */
    public function print_function_stack(string $message, int $loglevel = MIDCOM_LOG_DEBUG)
    {
        $this->logger->pushProcessor(function(LogRecord $record) {
            $stacktrace = "";
            foreach ($this->strip_debug_frames($this->get_backtrace()) as $number => $frame) {
                $stacktrace .= $number + 1;
                if (isset($frame['file'])) {
                    $stacktrace .= ": {$frame['file']}:{$frame['line']} ";
                }
                if (array_key_exists('class', $frame)) {
                    $stacktrace .= "{$frame['class']}::{$frame['function']}";
                } elseif (array_key_exists('function', $frame)) {
                    $stacktrace .= $frame['function'];
                } else {
                    $stacktrace .= 'require, include or eval';
                }
                $stacktrace .= "\n";
            }
            return $record->with(message: $record->message . "\n" . $stacktrace);
        });
        $this->log($message, $loglevel);
        $this->logger->popProcessor();
    }
}
