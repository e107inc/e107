<?php
/** Fixture theme: an admin side declared only by admin-scope stylesheets in theme.xml, rendering through a theme class and shipping no admin_theme.php. */

if(!defined('e107_INIT')) { exit; }

class theme implements e_theme_render
{
	public function init()
	{
	}

	public function tablestyle($caption, $text, $mode = '', $data = array())
	{
		echo "<div class='adminside-class-block'><h2>".$caption."</h2>".$text."</div>";
	}
}

$LAYOUT['default'] = "<div id='adminside-class'>{---}</div>";
