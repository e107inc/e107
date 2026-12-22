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
 * The FAQ categories a navigation link lists beneath itself are those the visitor may open.
 */
class faqs_sitelinkTest extends \Test\Unit
{
	const NAME = 'faqs_sitelinkTest';

	/** @var int a userclass the runtime user is not a member of */
	private $absentClass = 42;

	/** @var bool */
	private $createdTable = false;

	protected function _before()
	{
		require_once(e_PLUGIN.'faqs/e_sitelink.php');

		self::assertNotContains((string) $this->absentClass, explode(',', USERCLASS_LIST), 'This test needs a userclass the runtime user is outside of.');

		$this->createdTable = \Test\CoreTable::createDeclared('faqs_info', e_PLUGIN.'faqs/faqs_sql.php');

		$this->addCategory('limited', $this->absentClass, 1);
		$this->addCategory('nobody', e_UC_NOBODY, 2);
		$this->addCategory('members', e_UC_MEMBER, 5);
		$this->addCategory('all but a class', -$this->absentClass, 4);
		$this->addCategory('public', e_UC_PUBLIC, 3);
	}

	protected function _after()
	{
		if($this->createdTable)
		{
			\Test\CoreTable::drop('faqs_info');
		}
		else
		{
			e107::getDb()->createQueryBuilder()->delete('faqs_info')->where('faq_info_metad', self::NAME)->execute();
		}
	}

	public function testOnlyTheCategoriesTheVisitorMayOpenAreListedInTheirOrder()
	{
		$links = new faqs_sitelink();
		$listed = array();

		foreach($links->faqCategories() as $link)
		{
			if(strpos($link['link_name'], self::NAME) === 0)
			{
				$listed[$link['link_name']] = $link['link_description'];
			}
		}

		self::assertSame(array(
			self::NAME.' public'          => 'About public',
			self::NAME.' all but a class' => 'About all but a class',
			self::NAME.' members'         => 'About members',
		), $listed);
	}

	/**
	 * @param string $name
	 * @param int $class
	 * @param int $order
	 * @return void
	 */
	private function addCategory($name, $class, $order)
	{
		self::assertNotEmpty(e107::getDb()->createQueryBuilder()->insert('faqs_info')->insertGetId(array(
			'faq_info_title' => self::NAME.' '.$name,
			'faq_info_about' => 'About '.$name,
			'faq_info_class' => $class,
			'faq_info_order' => $order,
			'faq_info_metad' => self::NAME,
			'faq_info_metak' => '',
			'faq_info_icon'  => '',
			'faq_info_sef'   => self::NAME.'-'.$order,
		)));
	}
}
