<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

class linksListSearchTest extends \Test\Unit
{
	/** @var int */
	private $linkId;

	protected function _before()
	{
		$this->linkId = (int) e107::getDb()->createQueryBuilder()->insert('links')->insertGetId(array(
			'link_name'        => 'Quokka Link',
			'link_url'         => 'bilby.php',
			'link_description' => 'Numbat words',
			'link_category'    => 1,
			'link_class'       => 0,
		));
	}

	protected function _after()
	{
		e107::getDb()->createQueryBuilder()->delete('links')->where('link_id', $this->linkId)->execute();
	}

	/**
	 * @dataProvider wordsTheLinkHolds
	 * @param string $word
	 */
	public function testOneWordFindsASiteLink($word)
	{
		$page = $this->openAdminPage('e107_admin/links.php', 'mode=main&action=list&searchquery='.$word);
		$rows = self::pageXPath($page)->query("//table[contains(@class,'adminlist')]//tr[starts-with(@id,'row-')]");

		self::assertSame(1, $rows->length, $page);
		self::assertSame('row-'.$this->linkId, $rows->item(0)->getAttribute('id'));
	}

	public function wordsTheLinkHolds()
	{
		return array(
			'in its name'        => array('quokka'),
			'in its address'     => array('bilby'),
			'in its description' => array('numbat'),
		);
	}
}
