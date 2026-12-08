<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

class e_ranksTest extends \Test\Unit
{
	/** @var array */
	private $storedRanks = array();

	/** @var int[] */
	private $userIds = array();

	protected function _before()
	{
		$this->storedRanks = e107::getDb()->createQueryBuilder()->select('*')->from('generic')
			->where('gen_type', 'user_rank_data')->fetchAll();
		$this->deleteRanks();
	}

	protected function _after()
	{
		$this->deleteRanks();

		foreach($this->storedRanks as $row)
		{
			e107::getDb()->createQueryBuilder()->insert('generic')->values($row)->execute();
		}

		if($this->userIds)
		{
			e107::getDb()->createQueryBuilder()->delete('user')->whereIn('user_id', $this->userIds)->execute();
		}

		e107::getCache()->clear_sys('nomd5_user_ranks');
	}

	public function testAModeratorRankMissingFromTheTableFallsBackToTheDefault()
	{
		$this->seedAdminRanks();
		$this->seedLevels();

		$rank = (new e_ranks(true))->getRanks($this->member(0, ''), true);

		$this::assertStringContainsString("English_moderator.png'", $rank['special']);
		$this::assertNotSame('', $rank['name']);
	}

	public function testAdminRanksMissingFromTheTableFallBackToTheDefaults()
	{
		$this->seedLevels();
		$ranks = new e_ranks(true);

		$this::assertStringContainsString("English_main_admin.png'", $ranks->getRanks($this->member(1, '0'))['special']);
		$this::assertStringContainsString("English_admin.png'", $ranks->getRanks($this->member(1, 'x'))['special']);
	}

	public function testASpecialRankInTheTableIsKeptOverTheDefault()
	{
		$this->seedRank(3, 'Helper', 'lev5.png');
		$this->seedLevels();

		$rank = (new e_ranks(true))->getRanks($this->member(0, ''), true);

		$this::assertStringContainsString("lev5.png'", $rank['special']);
		$this::assertSame('Helper', $rank['name']);
	}

	public function testAMemberPassedAsARowIsRanked()
	{
		$this->seedLevels();

		$rank = (new e_ranks(true))->getRanks(array(
			'user_id'       => 990001,
			'user_admin'    => 0,
			'user_join'     => 0,
			'user_comments' => 0,
			'user_chats'    => 0,
			'user_visits'   => 0,
		));

		$this::assertSame(1, $rank['value']);
		$this::assertStringContainsString("lev1.png'", $rank['pic']);
	}

	public function testATableWithSpecialRanksButNoLevelRowsGivesNoLevelRank()
	{
		$this->seedAdminRanks();
		$ranks = new e_ranks(true);

		$this::assertSame(array(), $ranks->getRankData()['data']);

		$member = $ranks->getRanks($this->member(0, ''));
		$this::assertFalse($member['value']);
		$this::assertSame('', $member['pic']);
		$this::assertSame('', $member['name']);
		$this::assertArrayNotHasKey('special', $member);

		$owner = $ranks->getRanks($this->member(1, '0'));
		$this::assertFalse($owner['value']);
		$this::assertSame('', $owner['pic']);
		$this::assertSame('Site Owner', $owner['name']);
		$this::assertStringContainsString("English_main_admin.png'", $owner['special']);
	}

	/**
	 * @param int $special 1 main admin, 2 admin, 3 moderator, 0 a level
	 * @param string $name
	 * @param string $image
	 * @param int $thresh
	 * @return void
	 */
	private function seedRank($special, $name, $image, $thresh = 0)
	{
		e107::getDb()->createQueryBuilder()->insert('generic')->values(array(
			'gen_type'      => 'user_rank_data',
			'gen_datestamp' => $special,
			'gen_user_id'   => 0,
			'gen_ip'        => $name,
			'gen_intdata'   => $thresh,
			'gen_chardata'  => $image,
		))->execute();
	}

	/**
	 * @return void
	 */
	private function seedAdminRanks()
	{
		$this->seedRank(1, 'Site Owner', 'English_main_admin.png');
		$this->seedRank(2, 'Staff', 'English_admin.png');
	}

	/**
	 * @return void
	 */
	private function seedLevels()
	{
		$this->seedRank(0, 'Newcomer', 'lev1.png', 20);
		$this->seedRank(0, 'Regular', 'lev2.png', 100);
	}

	/**
	 * @param int $admin
	 * @param string $perms
	 * @return int the new member's user_id
	 */
	private function member($admin, $perms)
	{
		$name = 'e_ranksTest'.count($this->userIds);
		$id = (int) e107::getDb()->createQueryBuilder()->insert('user')->insertGetId(\Test\Rows::user(array(
			'user_name'      => $name,
			'user_loginname' => $name,
			'user_admin'     => $admin,
			'user_perms'     => $perms,
		)));
		$this->userIds[] = $id;

		return $id;
	}

	/**
	 * @return void
	 */
	private function deleteRanks()
	{
		e107::getDb()->createQueryBuilder()->delete('generic')->where('gen_type', 'user_rank_data')->execute();
	}
}
