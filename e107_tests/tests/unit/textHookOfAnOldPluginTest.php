<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The plugins that a site from e107 1.x names in the core preference `tohtml_hook`, which {@see e_parse::toHTML()} still asks.
 */
class textHookOfAnOldPluginTest extends \Codeception\Test\Unit
{
	use \Test\CorePrefs;

	const FOLDER = 'aaa_text_hook_test';

	public function testTheTextStaysAsItIsWhenThePluginNoLongerHasTheClass()
	{
		self::assertFileExists(e_PLUGIN.'linkwords/linkwords.php');
		self::assertSame('Some text', $this->shown('Some text', 'linkwords'));
	}

	public function testThePluginsNamedAfterItStillChangeTheText()
	{
		$this->getModule('\Helper\Unit')->writeAppFile('e107_plugins/'.self::FOLDER.'/'.self::FOLDER.'.php',
			"<?php\nclass e_".self::FOLDER." { function ".self::FOLDER."(\$text, \$area) { return '['.\$area.'] '.\$text; } }\n");

		self::assertSame('[BODY] Some text', $this->shown('Some text', 'linkwords,'.self::FOLDER));
	}

	/**
	 * @param string $text
	 * @param string $hooks the preference as e107 1.x stored it
	 * @return string what a page shows for the text
	 */
	private function shown($text, $hooks)
	{
		$restore = $this->withCorePrefs(array('tohtml_hook' => $hooks, 'e_tohtml_list' => null, 'e_parse_list' => null));

		try
		{
			$parser = new e_parse();

			return $parser->toHTML($text, true, 'BODY');
		}
		finally
		{
			$restore();
		}
	}
}
