<?php
/**
 * @package openpsa.test
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace test\org\openpsa\documents\handler\document;

use midcom_db_person;
use openpsa_testcase;
use midcom;
use org_openpsa_documents_document_dba;

/**
 * OpenPSA testcase
 *
 * @package openpsa.test
 */
class viewTest extends openpsa_testcase
{
    protected static midcom_db_person $_person;
    protected static org_openpsa_documents_document_dba $_document;

    public static function setUpBeforeClass() : void
    {
        self::$_person = self::create_user(true);

        $topic = self::get_component_node('org.openpsa.documents');
        self::$_document = self::create_class_object(org_openpsa_documents_document_dba::class, ['topic' => $topic->id]);
        self::$_document->backup_version();
    }

    public function testHandler_versions()
    {
        midcom::get()->auth->request_sudo('org.openpsa.documents');

        $data = $this->run_handler('org.openpsa.documents', 'document/versions/' . self::$_document->guid . '/');
        $this->assertEquals('document-versions', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_view()
    {
        midcom::get()->auth->request_sudo('org.openpsa.documents');

        $data = $this->run_handler('org.openpsa.documents', 'document/' . self::$_document->guid . '/');
        $this->assertEquals('document-view', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }
}
