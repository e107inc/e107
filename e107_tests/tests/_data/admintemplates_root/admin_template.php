<?php
/** Fixture: an admin_template.php in a theme's root folder, where core never reads one for the admin area. */

if(!defined('e107_INIT')) { exit; }

$ADMIN_TEMPLATE['header'] = "<div id='admintemplates-root-header'></div>";
$ADMIN_TEMPLATE['footer'] = "<div id='admintemplates-root-footer'></div>";
$ADMIN_TEMPLATE['modal'] = "<div id='admintemplates-root-modal'></div>";
