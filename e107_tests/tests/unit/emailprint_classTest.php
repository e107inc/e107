<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The icons {@see emailprint::render_emailprint()} links, in themes on each Bootstrap version and on none.
 */
class emailprint_classTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	public function testBootstrapThreeKeepsItsFontAwesomeIcons()
	{
		self::assertSame(array("<i class='fa fa-envelope' ></i>", "<i class='fa fa-print' ></i>"), $this->icons(array('BOOTSTRAP' => 3, 'FONTAWESOME' => 4)));
	}

	public function testLaterBootstrapsKeepTheirFontAwesomeIcons()
	{
		foreach(array(4, 5) as $bootstrap)
		{
			self::assertSame(array("<i class='fas fa-envelope' ></i>", "<i class='fas fa-print' ></i>"), $this->icons(array('BOOTSTRAP' => $bootstrap, 'FONTAWESOME' => 5)));
		}
	}

	public function testALaterBootstrapWithNoIconFontGetsThePicturesOfAThemeWithoutBootstrap()
	{
		$pictures = $this->icons(array('BOOTSTRAP' => false, 'FONTAWESOME' => false));

		self::assertStringContainsString("<img src='/e107_images/generic/email.png'", $pictures[0]);
		self::assertStringContainsString("<img src='/e107_images/generic/printer.png'", $pictures[1]);
		self::assertSame($pictures, $this->icons(array('BOOTSTRAP' => 4, 'FONTAWESOME' => false)));
		self::assertSame($pictures, $this->icons(array('BOOTSTRAP' => 5, 'FONTAWESOME' => false)));
	}

	/**
	 * @param array $constants the theme's
	 * @return string[] what is inside the email link and the print link of a news item
	 */
	private function icons(array $constants)
	{
		$php = "e107::getParser()->setFontAwesome(FONTAWESOME); ";
		$php .= "require_once(e_HANDLER.'emailprint_class.php'); ";
		$php .= "preg_match_all('#<a [^>]*>(.*?)</a>#', emailprint::render_emailprint('news', 1), \$found); ";
		$php .= "echo \"\\nEMAILPRINT_ICONS=\", json_encode(\$found[1]), \"\\n\"; ";

		list($output) = $this->runInBootedCliDefining($constants, $php, self::buffered());

		return self::reportedAfter($output, 'EMAILPRINT_ICONS=', 'the child printing the links');
	}
}
