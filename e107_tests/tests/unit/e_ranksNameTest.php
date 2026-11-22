<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A rank's name, as the rank images {@see e_ranks::getRanks()} builds carry it in their alt and title.
 */
class e_ranksNameTest extends \Test\Unit
{
	use \Test\HtmlAttributes;

	const STORED = 'x&#039; onload=&#039;rankname';

	const PLAIN = 'Elite &amp; co';

	/** @var int the member this test ranks */
	private $member;

	protected function _before()
	{
		$this->member = (int) e107::getDb()->createQueryBuilder()->insert('user')->insertGetId(array(
			'user_name'      => 'ranknametest',
			'user_loginname' => 'ranknametest',
			'user_email'     => 'ranknametest@example.test',
			'user_password'  => '',
			'user_join'      => time(),
			'user_ban'       => 0,
			'user_class'     => '',
		));
		self::assertGreaterThan(0, $this->member, 'the member was not stored');
	}

	protected function _after()
	{
		e107::getDb()->createQueryBuilder()->delete('user')->where('user_id', $this->member)->execute();
	}

	public function testTheRankNameStaysInsideTheImageAttributes()
	{
		$member = $this->ranks(self::STORED)->getRanks($this->member);
		self::assertSame(array(), $this->handlerAttributes($member['pic']), 'the rank name became attributes of the rank image: '.$member['pic']);
		self::assertSame(array("x' onload='rankname"), $this->attributesOf($member['pic'], '//img/@title'), 'the image must carry the name as its title');

		$admin = $this->ranks(self::STORED)->getRanks(1);
		self::assertSame(array(), $this->handlerAttributes($admin['special']), 'the main admin rank name became attributes of its image: '.$admin['special']);

		$plain = $this->ranks(self::PLAIN)->getRanks($this->member);
		self::assertStringContainsString(" alt='".self::PLAIN."' title='".self::PLAIN."'", $plain['pic'], 'a plain rank name must print as before');
		self::assertSame(e107::getParser()->toHTML(self::PLAIN, false, 'defs'), $plain['name'], 'the rank name itself is returned as before');
	}

	/**
	 * @param string $name every rank's gen_ip as stored
	 * @return e_ranks holding one rank and the three special ranks, all called $name
	 */
	private function ranks($name)
	{
		$ranks = new e_ranks();
		$rank = array('name' => $name, 'thresh' => 0, 'lan_pfx' => '', 'image' => 'lev1.png', 'id' => 1);
		$ranks->ranks = array('data' => array(1 => $rank), 'special' => array(1 => $rank, 2 => $rank, 3 => $rank));

		return $ranks;
	}
}
