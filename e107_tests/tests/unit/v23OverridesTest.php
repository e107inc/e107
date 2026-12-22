<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A theme or plugin class written for v2.3 loads on every PHP when it overrides a core method as v2.3 declares it (#7328).
 *
 * PHP 8 stops with a fatal error on an override that takes fewer arguments than its parent, or requires more; earlier versions warn.
 */
class v23OverridesTest extends \Test\Unit
{
	/**
	 * @dataProvider overrides
	 * @param string $parent the core class
	 * @param string[] $signatures its overridden methods, as v2.3.14 declares them
	 * @param string $file the file that declares the parent, where no autoloader finds it
	 */
	public function testAnOverrideDeclaredAsV23DeclaresItLoads($parent, array $signatures, $file = '')
	{
		$source = '';

		foreach($signatures as $signature)
		{
			$source .= $signature.' {} ';
		}

		$loaded = $this->outputOfBootedCli(($file === '' ? '' : 'require_once('.$file.'); ')
			.'class v23_override extends '.$parent.' { '.$source.'} echo "loaded ", get_parent_class("v23_override");');

		self::assertStringContainsString('loaded '.$parent, $loaded);
		self::assertStringNotContainsString('compatible with', $loaded);
	}

	/**
	 * @return array[]
	 */
	public function overrides()
	{
		return array(
			'script manager' => array('e_jsmanager', array(
				'public function requireCoreLib($file_path, $zone = 2)',
				'public function requirePluginLib($plugname, $file_path, $zone = 5)',
				'public function headerCore($file_path, $zone = 2, $pre = "", $post = "")',
				'public function headerTheme($file_path, $zone = 5, $pre = "", $post = "")',
				'public function headerPlugin($plugname, $file_path, $pre, $post)',
				'public function tryHeaderFile($file_path, $zone = 5)',
			), 'e_HANDLER."js_manager.php"'),
			'media' => array('e_media', array('public function getCategories($owner = "")')),
			'core loader' => array('e107', array(
				'public static function includeLan($path, $force = false)',
				'public function initCore($e107_paths, $e107_root_path, $e107_config_mysql_info, $e107_config_override = array())',
			)),
			'database check' => array('db_verify', array('function getFixQuery($mode, $table, $field, $sqlFileData, $engine = "MyISAM")'), 'e_HANDLER."db_verify_class.php"'),
			'FAQ shortcodes' => array('faqs_shortcodes', array('function sc_faq_answer()'), 'e_PLUGIN."faqs/faqs_shortcodes.php"'),
		);
	}
}
