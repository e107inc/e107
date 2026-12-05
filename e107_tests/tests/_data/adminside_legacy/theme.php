<?php
/** Fixture theme: an admin side declared by an admin-scope stylesheet, rendering through a global tablestyle() and no theme class, the shape a 1.x theme keeps. */

if(!defined('e107_INIT')) { exit; }

function tablestyle($caption, $text, $mode = '')
{
	echo "<div class='adminside-legacy-block'><h2>".$caption."</h2>".$text."</div>";
}

$LAYOUT['default'] = "<div id='adminside-legacy'>{---}</div>";
