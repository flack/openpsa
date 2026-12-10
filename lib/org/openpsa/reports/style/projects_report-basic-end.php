<?php
$url = $data['router']->generate('csv_export', ['filename' => $data['filename'] . '.csv']);
?>
        <form method="post" action="&(url);" onSubmit="return table2csv('org_openpsa_reports_basic_reporttable');">
            <input type="hidden" id="csvdata" name="org_openpsa_reports_csv" value="" />
            <input class="button" type="submit" value="<?php echo midcom::get()->i18n->get_string('download as CSV', 'org.openpsa.core'); ?>" />
        </form>
    </body>
</html>