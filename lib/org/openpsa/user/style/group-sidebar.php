<aside>
  <div class="area org_openpsa_helper_box">
    <h3><?php echo $data['l10n']->get('groups'); ?></h3>
    <?php
        midcom::get()->dynamic_load($data['router']->generate('group_list'));
    ?>
  </div>
</aside>