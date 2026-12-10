<?php
/**
 * @package openpsa.test
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

namespace test\org\openpsa\directmarketing\handler\campaign;

use midcom_db_person;
use openpsa_testcase;
use openpsa_test_campaign_helper;
use midcom;

/**
 * OpenPSA testcase
 *
 * @package openpsa.test
 */
class campaignTest extends openpsa_testcase
{
    protected static midcom_db_person $_person;

    public static function setUpBeforeClass() : void
    {
        self::$_person = self::create_user(true);
    }

    public function testHandler_view()
    {
        $helper = new openpsa_test_campaign_helper;
        $campaign = $helper->get_campaign();

        midcom::get()->auth->request_sudo('org.openpsa.directmarketing');

        $data = $this->run_handler('org.openpsa.directmarketing', 'campaign/' . $campaign->guid . '/');
        $this->assertEquals('view_campaign', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }

    public function testHandler_members()
    {
        $helper = new openpsa_test_campaign_helper;
        $campaign = $helper->get_campaign();

        midcom::get()->auth->request_sudo('org.openpsa.directmarketing');

        $data = $this->run_handler('org.openpsa.directmarketing', 'campaign/members/' . $campaign->guid . '/');
        $this->assertEquals('campaign_list_members', $data['handler_id']);

        midcom::get()->auth->drop_sudo();
    }
}
