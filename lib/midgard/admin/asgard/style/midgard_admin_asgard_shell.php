<?php
$identifier = $data['controller']->get_datamanager()->get_form()->getName() . '_code';
?>
<script type="text/javascript">
var midgard_admin_asgard_shell_identifier = '&(identifier);',
    midgard_admin_asgard_shell_lint_url = '&(data['lint_url']);';
</script>
<div class="object_edit">
<?php
$data['controller']->display_form();

$prefix = MIDCOM_STATIC_URL . midcom\datamanager\template\base::CODEMIRROR_PATH;
midcom::get()->head->add_jsfile($prefix . 'addon/lint/lint.js');
midcom::get()->head->add_stylesheet($prefix . 'addon/lint/lint.css');
?>
</div>

<div id="output-wrapper">
<h3>
    <?php echo $data['l10n']->get('script output'); ?>
    <span class="output-actions">
        <button type="button" id="maximize-output" title="<?php echo $data['l10n']->get('maximize'); ?>"><i class="fa fa-expand"></i></button>
        <button type="button" id="detach-output" title="<?php echo $data['l10n']->get('open in new window'); ?>"><i class="fa fa-external-link"></i></button>
    </span>
</h3>
<div class="resize-wrapper">
<iframe name="shell-runner" id="shell-runner" frameborder="0" src="./?ajax"></iframe>
</div>
</div>