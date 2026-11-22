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
 * The type the sitemap's import stores with each link as it was posted, beside the link on the public HTML sitemap.
 */
class gsitemapShowTypeTest extends \Test\Unit
{
	use \Test\HtmlAttributes;

	const NAME = 'gsitemapShowTypeTest';

	/** @var bool */
	private $createdTable = false;

	protected function _before()
	{
		$this->createdTable = \Test\CoreTable::createDeclared('gsitemap', e_PLUGIN.'gsitemap/gsitemap_sql.php');
	}

	protected function _after()
	{
		if($this->createdTable)
		{
			\Test\CoreTable::drop('gsitemap');
		}
		else
		{
			e107::getDb()->createQueryBuilder()->delete('gsitemap')->where('gsitemap_name', self::NAME)->execute();
		}
	}

	public function testAStoredTypeHoldingMarkupPrintsAsText()
	{
		$item = $this->listedWithType('<b onmouseover="gsitemapShowTypeTest()">Page</b>');

		self::assertSame(array(), $this->handlerAttributes($item), $item);
		self::assertStringStartsWith('&lt;b onmouseover=', $item);
	}

	/**
	 * @dataProvider plainTypes
	 * @param string $stored
	 * @param string $printed
	 */
	public function testAPlainTypePrintsAsBefore($stored, $printed)
	{
		self::assertStringStartsWith($printed.': <a ', $this->listedWithType($stored));
	}

	public function testATypeNamingALanguageTermPrintsTheTerm()
	{
		self::assertStringStartsWith(defset('LAN_NAME', 'LAN_NAME').': <a ', $this->listedWithType('LAN_NAME'));
	}

	/**
	 * @return array the type as the import or the edit form stores it, and as the sitemap prints it
	 */
	public function plainTypes()
	{
		return array(
			'a plain word'                => array('Page', 'Page'),
			'one holding a bare & and \'' => array("Links & what's new", "Links &amp; what's new"),
			'one the edit form encoded'   => array('Q&amp;A &#039;now&#039;', "Q&amp;A 'now'"),
		);
	}

	/**
	 * @param string $type the type as stored
	 * @return string the sitemap's list item for the link, from the type to the end of the item
	 */
	private function listedWithType($type)
	{
		e107::getDb()->createQueryBuilder()->insert('gsitemap')->values(array(
			'gsitemap_name'     => self::NAME,
			'gsitemap_url'      => 'page.php',
			'gsitemap_lastmod'  => '0',
			'gsitemap_freq'     => 'daily',
			'gsitemap_priority' => '0.5',
			'gsitemap_cat'      => $type,
			'gsitemap_active'   => e_UC_PUBLIC,
		))->execute();

		$page = $this->renderInBootedCli('gsitemap.php', "\$_GET['show'] = 1; e107::getConfig()->setPref('plug_installed/gsitemap', '1.0'); ", '', array('e_QUERY' => 'show'));

		self::assertSame(1, preg_match('#<li>((?:(?!<li>).)*>'.self::NAME.'</a>)</li>#s', $page, $item), "the link was not listed:\n".$page);

		return $item[1];
	}
}
