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
 * {@see wysiwyg::getEngine()} names the engine the plugin's `engine` preference names while the site can read that engine's script, and TinyMCE 4 otherwise, with what a page needs to load it and to insert what a dialog hands over.
 */
class wysiwygGetEngineTest extends \Test\Unit
{
	/** @var callable|null */
	private $restoreEngine;

	protected function _before()
	{
		require_once(e_PLUGIN.'tinymce4/wysiwyg_class.php');
	}

	protected function _after()
	{
		if($this->restoreEngine !== null)
		{
			call_user_func($this->restoreEngine);
		}
	}

	/**
	 * @return array[] what the `engine` preference holds, and the engine that names
	 */
	public function storedEngines()
	{
		return array(
			'no preference' => array(null, 'tinymce4'),
			'default'       => array('', 'tinymce4'),
			'TinyMCE 4'     => array('tinymce4', 'tinymce4'),
			'HugeRTE'       => array('hugerte', 'hugerte'),
			'unknown'       => array('tinymce5', 'tinymce4'),
			'other case'    => array('HugeRTE', 'tinymce4'),
			'padded'        => array(' hugerte', 'tinymce4'),
			'a folder path' => array('hugerte/../tinymce4', 'tinymce4'),
			'not a string'  => array(array('hugerte'), 'tinymce4'),
			'a number'      => array(1, 'tinymce4'),
			'true'          => array(true, 'tinymce4'),
		);
	}

	/**
	 * @dataProvider storedEngines
	 * @param mixed $stored
	 * @param string $name
	 */
	public function testThePreferenceNamesTheEngineWhereTheSiteHasIt($stored, $name)
	{
		$this->haveEngine($stored);

		$this->assertSame($name, $this->engine()['name']);
	}

	public function testHugerteWhoseScriptTheSiteCannotReadGivesWayToTinyMce4()
	{
		$script = 'e107_plugins/tinymce4/engines/hugerte/hugerte.min.js';
		$this->haveEngine('hugerte');
		$this->assertSame('hugerte', $this->engine()['name'], 'precondition: with its script in place, the preference names HugeRTE');

		\Helper\AppFileRegistry::park($script);
		$shipped = file_get_contents(e_BASE.$script);
		$this->deleteAppFile($script);

		try
		{
			$this->assertSame('tinymce4', $this->engine()['name']);
		}
		finally
		{
			$this->writeAppFile($script, $shipped);
		}
	}

	/**
	 * @return array[] the engine, and the row it gives with its base written from the plugins' folder
	 */
	public function engineRows()
	{
		return array(
			'TinyMCE 4' => array('tinymce4', array(
				'name'          => 'tinymce4',
				'base'          => 'tinymce4/engines/tinymce4',
				'script'        => 'tinymce.min.js',
				'preInit'       => 'tinyMCEPreInit',
				'insertCommand' => 'mceInsertRawHTML',
			)),
			'HugeRTE'   => array('hugerte', array(
				'name'          => 'hugerte',
				'base'          => 'tinymce4/engines/hugerte',
				'script'        => 'hugerte.min.js',
				'preInit'       => 'hugerte',
				'insertCommand' => 'mceInsertContent',
			)),
		);
	}

	/**
	 * @dataProvider engineRows
	 * @param string $stored
	 * @param array $row
	 */
	public function testEachEngineGivesWhatAPageLoadsAndCalls($stored, array $row)
	{
		$this->haveEngine($stored);
		$script = file_get_contents(e_PLUGIN.$row['base'].'/'.$row['script']);
		$row['base'] = e_PLUGIN_ABS.$row['base'];

		$this->assertSame($row, $this->engine());
		$this->assertStringContainsString($row['preInit'], $script, 'the script reads its base and suffix from that global');
		$this->assertStringContainsString($row['insertCommand'], $script, 'the engine has that command');
	}

	/**
	 * @param mixed $stored what the plugin's `engine` preference is to hold until the test ends, null for nothing
	 * @return void
	 */
	private function haveEngine($stored)
	{
		$this->restoreEngine = $this->withConfigPrefs(e107::getPlugConfig('tinymce4'), array('engine' => $stored));
	}

	/**
	 * @return array {@see wysiwyg::getEngine()} of a new instance
	 */
	private function engine()
	{
		$wysiwyg = new wysiwyg();

		return $wysiwyg->getEngine();
	}
}
