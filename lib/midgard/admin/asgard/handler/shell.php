<?php
/**
 * @package midgard.admin.asgard
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

use midcom\datamanager\datamanager;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Shell interface
 *
 * @package midgard.admin.asgard
 */
class midgard_admin_asgard_handler_shell extends midcom_baseclasses_components_handler
{
    use midgard_admin_asgard_handler;

    private bool $ajax;

    public function _on_initialize()
    {
        midcom::get()->auth->require_user_do('midgard.admin.asgard:manage_objects', class: 'midgard_admin_asgard_plugin');
    }

    public function _handler_shell(Request $request, array &$data)
    {
        $controller = datamanager::from_schemadb($this->_config->get('schemadb_shell'))
            ->get_controller();

        switch ($controller->handle($request)) {
            case 'save':
                $data['code'] = $controller->get_form_values()['code'];
                break;

            case 'edit':
                foreach ($controller->get_errors() as $error) {
                    midcom::get()->uimessages->add($this->_l10n->get($this->_component), $error, 'error');
                }
        }

        $data['controller'] = $controller;
        $data['view_title'] = $this->_l10n->get('shell');
        $data['lint_url'] = $this->router->generate('shell_lint');
        $data['dba_classes'] = $this->get_dba_classes();

        midcom::get()->head->add_jsfile(MIDCOM_STATIC_URL . '/midgard.admin.asgard/shell.js');

        $data['asgard_toolbar'] = $this->_prepare_toolbar();

        // Set the breadcrumb data
        $this->add_breadcrumb($this->router->generate('welcome'), $this->_l10n->get($this->_component));
        $this->add_breadcrumb($this->router->generate('shell'), $data['view_title']);
        $this->ajax = $request->query->has('ajax');
        return $this->get_response();
    }

    /**
     * Get DBA class names for autocompletion
     */
    private function get_dba_classes() : array
    {
        $classes = [];
        foreach (array_keys(midcom::get()->componentloader->get_manifests()) as $component) {
            $classes = array_merge($classes, array_values(midcom::get()->dbclassloader->get_component_classes($component)));
        }
        $classes = array_unique($classes);
        sort($classes);
        return $classes;
    }

    private function _prepare_toolbar() : midgard_admin_asgard_toolbar
    {
        $toolbar = new midgard_admin_asgard_toolbar();
        $buttons = [
            [
                MIDCOM_TOOLBAR_LABEL => $this->_l10n->get('save in browser'),
                MIDCOM_TOOLBAR_GLYPHICON => 'floppy-o',
                MIDCOM_TOOLBAR_ACCESSKEY => 's',
                MIDCOM_TOOLBAR_OPTIONS => ['id' => 'save-script']
            ],
            [
                MIDCOM_TOOLBAR_LABEL => $this->_l10n->get('restore from browser'),
                MIDCOM_TOOLBAR_GLYPHICON => 'recycle',
                MIDCOM_TOOLBAR_ACCESSKEY => 'r',
                MIDCOM_TOOLBAR_OPTIONS => ['id' => 'restore-script']
            ],
            [
                MIDCOM_TOOLBAR_LABEL => $this->_l10n->get('clear all'),
                MIDCOM_TOOLBAR_GLYPHICON => 'trash',
                MIDCOM_TOOLBAR_ACCESSKEY => 'r',
                MIDCOM_TOOLBAR_OPTIONS => ['id' => 'clear-script']
            ]
        ];
        $toolbar->add_items($buttons);
        return $toolbar;
    }

    public function _show_shell(string $handler_id, array &$data)
    {
        if (!$this->ajax) {
            midcom_show_style('midgard_admin_asgard_shell');
        } else {
            midcom::get()->cache->content->enable_live_mode();
            ob_implicit_flush();
            midcom_show_style('midgard_admin_asgard_shell_runner');
            ob_implicit_flush(false);
        }
    }

    /**
     * Syntax check for the shell editor
     */
    public function _handler_lint(Request $request) : JsonResponse
    {
        $errors = [];
        try {
            token_get_all($request->request->getString('code'), TOKEN_PARSE);
        } catch (ParseError $e) {
            $errors[] = [
                'line' => $e->getLine(),
                'message' => $e->getMessage()
            ];
        }
        return new JsonResponse($errors);
    }
}
