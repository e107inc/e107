<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The icon {EMAIL_ITEM} and {PRINT_ITEM} link, in themes on each Bootstrap version and on none.
 */
class email_item_print_itemTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	public function testBootstrapThreeKeepsItsGlyphicons()
	{
		self::assertSame(array(
			"<a href='/email.php?news.1' title=\"Email\" ><span class='glyphicon glyphicon-envelope' aria-hidden='true'></span></a>",
			"<a href='/print.php?news.1' title=\"Print\" ><span class='glyphicon glyphicon-print' aria-hidden='true'></span></a>",
		), $this->links(array('BOOTSTRAP' => 3, 'FONTAWESOME' => 4)));
	}

	public function testLaterBootstrapsGetAFontAwesomeIcon()
	{
		foreach(array(4, 5) as $bootstrap)
		{
			self::assertSame(array(
				"<a href='/email.php?news.1' title=\"Email\" ><i class='fas fa-envelope' ></i></a>",
				"<a href='/print.php?news.1' title=\"Print\" ><i class='fas fa-print' ></i></a>",
			), $this->links(array('BOOTSTRAP' => $bootstrap, 'FONTAWESOME' => 5)));
		}
	}

	public function testAThemeWithNoIconFontGetsThePictures()
	{
		$pictures = array(
			"<a href='/email.php?news.1' title=\"Email\" ><img src='/e107_images/generic/email.png' style='border:0' alt='Email' class='icon S16 action' /></a>",
			"<a href='/print.php?news.1' title=\"Print\" ><img src='/e107_images/generic/printer.png' style='border:0' alt='Print'  class='icon S16 action'  /></a>",
		);

		self::assertSame($pictures, $this->links(array('BOOTSTRAP' => false, 'FONTAWESOME' => false)));
		self::assertSame($pictures, $this->links(array('BOOTSTRAP' => 5, 'FONTAWESOME' => false)));
		self::assertSame($pictures, $this->links(array('BOOTSTRAP' => 5, 'FONTAWESOME' => true)), 'a Font Awesome version core has no glyphs for');
	}

	/**
	 * @param array $constants the theme's
	 * @return string[] what the two shortcodes print
	 */
	private function links(array $constants)
	{
		$php = "\$tp = e107::getParser(); \$tp->setFontAwesome(FONTAWESOME); ";
		$php .= "echo \"\\nITEM_LINKS=\", json_encode(array(\$tp->parseTemplate('{EMAIL_ITEM=Email^news.1}'), \$tp->parseTemplate('{PRINT_ITEM=Print^news.1}'))), \"\\n\"; ";

		list($output) = $this->runInBootedCliDefining($constants, $php, self::buffered());

		return self::reportedAfter($output, 'ITEM_LINKS=', 'the child printing the links');
	}
}
