<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * e_news_item::visibleToClasses() admits a news item when the 2.3.x method of the same name does, for each class list and date below.
 */
class newsVisibleToClassesTest extends \Test\Unit
{
	use \Test\NewsRows;

	const GUEST = '0,252';
	const MEMBER = '0,253';

	protected function _before()
	{
		require_once(e_HANDLER.'news_class.php');
	}

	protected function _after()
	{
		$this->removeNewsItems();
	}

	/**
	 * @return array[] the visitor's class ids, the item's news columns, and whether release/v2.3.x's twin admits the item
	 */
	public function items()
	{
		return array(
			'a guest, an item for everybody'                   => array(self::GUEST, array(), true),
			'a guest, an item for guests'                      => array(self::GUEST, array('news_class' => '252'), true),
			'a guest, an item for members'                     => array(self::GUEST, array('news_class' => '253'), false),
			'a member, an item for members'                    => array(self::MEMBER, array('news_class' => '253'), true),
			'a member, an item for guests'                     => array(self::MEMBER, array('news_class' => '252'), false),
			'a member, an item for one of its classes'         => array(self::MEMBER, array('news_class' => '254,253'), true),
			'a member, an item for other classes'              => array(self::MEMBER, array('news_class' => '254,250'), false),
			'a guest, an item for everybody among others'      => array(self::GUEST, array('news_class' => '254,0'), true),
			'a member, an item set to No One'                  => array(self::MEMBER, array('news_class' => '255'), false),
			'a member, No One among its classes'               => array(self::MEMBER, array('news_class' => '253,255'), false),
			'a main admin, an item set to No One'              => array('0,250,253,254', array('news_class' => '255'), false),
			'a guest, an item before its start date'           => array(self::GUEST, array('news_start' => time() + 3600), false),
			'a guest, an item after its start date'            => array(self::GUEST, array('news_start' => time() - 3600), true),
			'a guest, an item after its end date'              => array(self::GUEST, array('news_end' => time() - 3600), false),
			'a guest, an item before its end date'             => array(self::GUEST, array('news_end' => time() + 3600), true),
			'a member, a members item after its end date'      => array(self::MEMBER, array('news_class' => '253', 'news_end' => time() - 3600), false),
		);
	}

	/**
	 * @dataProvider items
	 * @param string $classes
	 * @param array $columns
	 * @param bool $admitted
	 */
	public function testAnItemIsAdmittedAsOnReleaseV23x($classes, array $columns, $admitted)
	{
		$id = $this->haveNewsItem('newsVisibleToClassesTest', $columns);

		$this->assertSame($admitted, $this->admits(e_news_item::visibleToClasses($classes, ''), $id));
	}

	public function testTheDefaultAliasIsTheNewsTablesUsualOne()
	{
		$id = $this->haveNewsItem('newsVisibleToClassesTest');

		$this->assertTrue($this->admits(e_news_item::visibleToClasses(self::GUEST), $id, 'n'));
	}

	/**
	 * @return array[] the class ids and alias a caller passes, neither of which names what it should
	 */
	public function refusedArguments()
	{
		return array(
			'a class name among the ids' => array('0,member', ''),
			'no class at all'            => array('', ''),
			'an alias with a space'      => array(self::GUEST, 'n x'),
		);
	}

	/**
	 * @dataProvider refusedArguments
	 * @param string $classes
	 * @param string $alias
	 */
	public function testArgumentsThatNameNoClassOrAliasAreRefused($classes, $alias)
	{
		$this->expectException(InvalidArgumentException::class);

		e_news_item::visibleToClasses($classes, $alias);
	}

	/**
	 * @param \e107\Database\SqlFragment $condition
	 * @param int $id
	 * @param string $alias the news table's alias the condition was built for, '' for none
	 * @return bool whether the condition admits the news item $id
	 */
	private function admits($condition, $id, $alias = '')
	{
		$prefix = ($alias === '') ? '' : $alias.'.';
		$found = e107::getDb()->createQueryBuilder()->select($prefix.'news_id')->from('news', ($alias === '') ? null : $alias)
			->where($prefix.'news_id', $id)->where($condition)->fetchAll();

		return count($found) === 1;
	}
}
