<?php
/**
 * @package openpsa.test
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace test\midgard\admin\asgard\handler;

use openpsa_testcase;
use midcom;
use Symfony\Component\HttpFoundation\Request;

/**
 * OpenPSA testcase
 *
 * @package openpsa.test
 */
class shellTest extends openpsa_testcase
{
    public function testHandler_shell()
    {
        $this->create_user(true);
        midcom::get()->auth->request_sudo('midgard.admin.asgard');

        $data = $this->run_handler('net.nehmer.static', ['__mfa', 'asgard', 'shell']);
        $this->assertEquals('shell', $data['handler_id']);
        $this->assertContains('midcom_db_topic', $data['dba_classes']);
        $this->assertContains('org_openpsa_invoices_invoice_dba', $data['dba_classes']);
        $sorted = $data['dba_classes'];
        sort($sorted);
        $this->assertSame($sorted, $data['dba_classes']);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_lint()
    {
        $this->create_user(true);
        midcom::get()->auth->request_sudo('midgard.admin.asgard');

        $errors = $this->lint("<?php\necho 'test';\n?>\n<p>html</p>");
        $this->assertSame([], $errors);

        $errors = $this->lint("<p>html</p>\n<?php\necho 'test'\necho 'test';");
        $this->assertCount(1, $errors);
        $this->assertSame(4, $errors[0]['line']);
        $this->assertStringContainsString('syntax error', $errors[0]['message']);

        midcom::get()->auth->drop_sudo();
    }

    private function lint(string $code) : array
    {
        $request = Request::create('/', 'POST', ['code' => $code]);
        $data = $this->run_handler('net.nehmer.static', ['__mfa', 'asgard', 'shell', 'lint'], $request);
        $this->assertEquals('shell_lint', $data['handler_id']);
        return json_decode($data['__openpsa_testcase_response']->getContent(), true);
    }
}
