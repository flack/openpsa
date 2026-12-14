<?php
/**
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace midcom\datamanager\test\validation;

use midcom\datamanager\validation\phpValidator;
use PHPUnit\Framework\TestCase;

class phpValidatorTest extends TestCase
{
    public function testLint_valid()
    {
        $code = <<<'PHP'
<?php
namespace net\nehmer\test;

use midcom\datamanager\validation\phpValidator;

$x = new \net\nehmer\comments\viewer;
$y = \utils\xml::class . "a\\nb\t\0" . '\v\e\\';
PHP;
        $this->assertNull(phpValidator::lint($code));
    }

    public function testLint_invalid()
    {
        $code = "<?php\n\$x = 1;\n\$y = ;\n";
        $this->assertStringContainsString('3', phpValidator::lint($code));
    }
}
