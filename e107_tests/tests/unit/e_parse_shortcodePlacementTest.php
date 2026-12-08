<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Shortcode Placement debugging ([debug=sc]) shows an administrator each shortcode with the parameters it was written with, in either parameter form.
 */
class e_parse_shortcodePlacementTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	/**
	 * @return array
	 */
	public function writtenShortcodes()
	{
		return array(
			'named parameters'  => array('{PLACEMENT_PROBE: size=2x&class=<b>}', '<strong>{PLACEMENT_PROBE: size=2x&amp;class=&lt;b&gt;}</strong>'),
			'a plain parameter' => array('{PLACEMENT_PROBE=<b>}', '<strong>{PLACEMENT_PROBE=&lt;b&gt;}</strong>'),
			'no parameter'      => array('{PLACEMENT_PROBE}', '<strong>{PLACEMENT_PROBE}</strong>'),
		);
	}

	/**
	 * @dataProvider writtenShortcodes
	 * @param string $template
	 * @param string $shown
	 */
	public function testAnAdministratorSeesTheShortcodeAsWritten($template, $shown)
	{
		$page = $this->outputOfBootedCli('error_reporting(E_ALL); echo "@@PAGE@@", e107::getParser()->parseTemplate('.var_export($template, true).', true), "@@END@@";',
			'', array('E107_DEBUG_LEVEL' => 4096));

		$this->assertStringContainsString('@@PAGE@@'.$shown.'@@END@@', $page, "The placement marker was not shown as written:\n".$page);
	}
}
