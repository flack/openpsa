<?php
$tree = new org_openpsa_widgets_tree(org_openpsa_products_product_group_dba::class, 'up');
$tree->title_fields = ['title', 'code'];
$tree->link_callback = fn(string $guid) => $data['router']->generate('list_group', ['guid' => $guid]);
?>
<div class="area org_openpsa_helper_box">
<h3><?php echo $data['l10n']->get('groups'); ?></h3>
<?php
$tree->render();
?>
</div>
