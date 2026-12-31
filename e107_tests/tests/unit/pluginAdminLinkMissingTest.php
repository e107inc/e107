<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A plugin.xml whose adminLinks tag holds no link is read as one without the tag.
 */
class pluginAdminLinkMissingTest extends \Codeception\Test\Unit
{
	const FOLDER = 'aa_adminlink_test';

	const FILE = 'e107_plugins/aa_adminlink_test/plugin.xml';

	protected function _after()
	{
		$this->getModule('\Helper\Unit')->deleteAppFile(self::FILE);
		e107::getPlug()->clearCache();
	}

	/**
	 * @dataProvider tagsWithoutALink
	 * @param string $tag
	 */
	public function testThePluginIsReadAsOneWithoutAnAdminPage($tag)
	{
		$this->getModule('\Helper\Unit')->writeAppFile(self::FILE, '<?xml version="1.0" encoding="utf-8"?>
<e107Plugin name="Admin link test" version="1.0" date="2026-12-30" compatibility="2.0" installRequired="true">
<author name="e107" url="https://e107.org" />
<summary>x</summary>
<description>x</description>
<category>misc</category>
'.$tag.'
</e107Plugin>
');

		$plugin = e107::getPlug()->clearCache()->load(self::FOLDER);

		self::assertSame('Admin link test', $plugin->getName());
		self::assertFalse($plugin->getAdminUrl());
		self::assertFalse($plugin->getAdminCaption());

		$legacy = e107::getPlugin();

		self::assertTrue($legacy->parse_plugin_xml(self::FOLDER));
		self::assertSame('', $legacy->plug_vars['administration']['configFile']);
	}

	/**
	 * @return array
	 */
	public function tagsWithoutALink()
	{
		return array(
			'no tag'                    => array(''),
			'an empty tag'              => array('<adminLinks></adminLinks>'),
			'a closed tag'              => array('<adminLinks />'),
			'a text'                    => array('<adminLinks>none</adminLinks>'),
			'a link without attributes' => array('<adminLinks><link>admin_config.php</link></adminLinks>'),
		);
	}
}
