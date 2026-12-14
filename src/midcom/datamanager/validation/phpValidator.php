<?php
/**
 * @copyright CONTENT CONTROL GmbH, http://www.contentcontrol-berlin.de
 */

namespace midcom\datamanager\validation;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use midcom;

class phpValidator extends ConstraintValidator
{
    public function validate($value, Constraint $constraint) : void
    {
        if (trim((string) $value) === '') {
            return;
        }
        if ($error = self::lint($value)) {
            $this->context
                ->buildViolation($error)
                ->addViolation();
        }
    }

    public static function lint(string $input) : ?string
    {
        // Pass the code via stdin without a shell, so that backslashes
        // (e.g. in namespaces) arrive unmodified
        $process = proc_open(['php', '-l'], [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['redirect', 1]
        ], $pipes);
        if (!is_resource($process)) {
            debug_add('Could not start php -l', MIDCOM_LOG_WARN);
            return null;
        }
        fwrite($pipes[0], $input);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $return_status = proc_close($process);
        debug_add("php -l returned: " . $output);

        if ($return_status !== 0) {
            if (str_contains($output, 'No syntax errors detected in ')) {
                // We have an error, but it's most likely a false positive, e.g. a PHP startup error
                return null;
            }
            // Depending on display_errors/log_errors, the message can appear once or twice,
            // with or without blank lines, so don't rely on its position in the output
            $line = preg_match('/ on line (\d+)/', $output, $matches) ? $matches[1] : '?';
            $l10n = midcom::get()->i18n->get_l10n('midcom.datamanager');

            return sprintf($l10n->get('type php: parse error in line %s'), $line);
        }
        return null;
    }
}
