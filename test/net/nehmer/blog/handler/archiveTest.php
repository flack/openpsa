<?php
/**
 * @package openpsa.test
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace test\net\nehmer\blog\handler;

use midcom_db_topic;
use openpsa_testcase;
use midcom_db_article;
use midcom;

/**
 * OpenPSA testcase
 *
 * @package openpsa.test
 */
class archiveTest extends openpsa_testcase
{
    protected static midcom_db_topic $_topic;
    protected static midcom_db_article $_article;

    public static function setUpBeforeClass() : void
    {
        self::$_topic = self::get_component_node('net.nehmer.blog');
        $article_properties = [
            'topic' => self::$_topic->id,
            'name' => \midcom_helper_misc::urlize(__CLASS__) . time()
        ];
        self::$_article = self::create_class_object(midcom_db_article::class, $article_properties);
    }

    public function testHandler_welcome()
    {
        midcom::get()->auth->request_sudo('net.nehmer.blog');

        $data = $this->run_handler(self::$_topic, 'archive/');
        $this->assertEquals('archive-welcome', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_year()
    {
        midcom::get()->auth->request_sudo('net.nehmer.blog');

        $data = $this->run_handler(self::$_topic, 'archive/year/' . date('Y') . '/');
        $this->assertEquals('archive-year', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_month()
    {
        midcom::get()->auth->request_sudo('net.nehmer.blog');

        $data = $this->run_handler(self::$_topic, 'archive/month/' . date('Y') . '/' . date('m') . '/');
        $this->assertEquals('archive-month', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_year_category()
    {
        midcom::get()->auth->request_sudo('net.nehmer.blog');

        $data = $this->run_handler(self::$_topic, 'archive/year/' . date('Y') . '/dummy/');
        $this->assertEquals('archive-year-category', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }
}
