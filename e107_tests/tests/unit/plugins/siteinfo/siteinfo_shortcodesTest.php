<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * @group plugins
 *
 * The address {SITEBUTTON} prints for the site button's picture.
 */
class siteinfo_shortcodesTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\ScratchFiles;

	protected function _after()
	{
		$this->removeScratch();
	}

	public function testAButtonInTheImagesFolderPrintsItsAddress()
	{
		self::assertStringContainsString('<img src="'.e_IMAGE_ABS.'button.png"', $this->buttonStoredAs('{e_IMAGE}button.png'));
	}

	public function testAButtonFromTheMediaManagerPrintsItsAddress()
	{
		self::assertStringContainsString('<img src="'.e_MEDIA_IMAGE_ABS.'2026-12/button.png"', $this->buttonStoredAs('{e_MEDIA_IMAGE}2026-12/button.png'));
	}

	public function testAButtonOnAnotherSitePrintsItsAddress()
	{
		self::assertStringContainsString('<img src="https://example.test/button.png"', $this->buttonStoredAs('https://example.test/button.png'));
	}

	public function testAButtonStoredByVersionOneIsFoundFromTheImagesFolder()
	{
		foreach(array('button.png', 'buttons/button.png', '../e107_files/public/button.png', '/button.png') as $stored)
		{
			self::assertStringContainsString('<img src="'.e_IMAGE_ABS.$stored.'"', $this->buttonStoredAs($stored));
		}
	}

	public function testASiteWithoutAButtonPrintsNone()
	{
		self::assertSame('', $this->buttonStoredAs(''));
	}

	public function testTheButtonInAnEmailLeavesItsFolderForTheMailerToFillIn()
	{
		$copy = $this->makeMediaTemp().'800x61_button.png';

		try
		{
			$printed = $this->buttonStoredAs('{e_IMAGE}button.png', array('type' => 'email', 'h' => 61));
		}
		finally
		{
			self::removeFiles(array($copy));
		}

		self::assertStringContainsString('<img src="{e_MEDIA}temp/800x61_button.png"', $printed);
	}

	/**
	 * @param string $stored the sitebutton preference, which the child holds from its boot on
	 * @param array $parm the shortcode's parameters
	 * @return string what {SITEBUTTON} prints
	 */
	private function buttonStoredAs($stored, array $parm = array())
	{
		$php = "e107::getConfig()->set('sitebutton', ".var_export($stored, true)."); ";
		$php .= "require_once(e_PLUGIN.'siteinfo/e_shortcode.php'); ";
		$php .= "\$sc = new siteinfo_shortcodes(); echo '@@', \$sc->sc_sitebutton(".var_export($parm, true)."), '@@'; ";

		$printed = $this->outputOfBootedCli($php, '', array('SITEBUTTON' => e107::getParser()->replaceConstants($stored, 'abs')));

		self::assertSame(1, preg_match('/@@(.*)@@/s', $printed, $match), $printed);

		return $match[1];
	}
}
