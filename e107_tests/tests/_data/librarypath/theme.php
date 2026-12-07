<?php
/** Fixture theme: draws its boxes plainly; its theme_library.php is what the tests read. */

if(!defined('e107_INIT')) { exit; }

function tablestyle($caption, $text, $mode = '')
{
	echo "<div class='librarypath-box'><h2>".$caption."</h2>".$text."</div>";
}

$LAYOUT['default'] = '{---}';
