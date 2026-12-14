<tr class="orphaned">
    <td><input type="checkbox" name="midgard_admin_user_orphaned[]" value="<?php echo $data['account']->guid; ?>"<?php echo midcom::get()->auth->admin ? '' : ' disabled="disabled"'; ?> /></td>
    <?php
    foreach ($data['list_fields'] as $field) {
        $value = '';
        if ($field == 'username') {
            $value = htmlspecialchars($data['account']->login);
            if ($data['allow_manage_accounts'] && midcom::get()->auth->admin) {
                $value = '<a href="' . $data['router']->generate('user_edit_account', ['guid' => $data['account']->guid]) . '">' . $value . '</a>';
            }
        }
        echo "<td>{$value}</td>\n";
    }
    ?>
    <td>&nbsp;</td>
</tr>
