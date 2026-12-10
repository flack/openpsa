<div class="content-with-sidebar">
    <div class="main">
	    <?php
	    $data['view']->display_view(true);
        midcom::get()->dynamic_load($data['router']->generate('user_list_members', ['guid' => $data['group']->guid]));
        ?>
    </div>
    <?php midcom_show_style('group-sidebar'); ?>
</div>
