<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The post counter the chatbox's chat.php takes down when a moderator deletes posts.
 *
 * @group plugins
 * @see https://github.com/e107inc/e107/issues/6667
 */
class chatCountersTest extends \Test\Unit
{
	use \Test\InstalledPlugins;
	use \Test\RefusedStatements;

	const POSTER = 'chatCountersTest';

	/** @var int[] user_id => the user_chats it starts with */
	private $posters = array();

	/** @var int[] cb_id, one post per poster */
	private $posts = array();

	protected function _before()
	{
		$this->installPluginFor('chatbox_menu', 'chatbox');

		foreach(array(0, 2) as $count)
		{
			$name = self::POSTER.$count;

			$poster = (int) e107::getDb()->createQueryBuilder()->insert('user')->insertGetId(\Test\Rows::user(array(
				'user_name'      => $name,
				'user_loginname' => $name,
				'user_email'     => 'chat-counters-'.$count.'@e107help.test',
				'user_chats'     => $count,
			)));

			$this->posters[$poster] = $count;
			$this->posts[] = (int) e107::getDb()->createQueryBuilder()->insert('chatbox')->insertGetId(array(
				'cb_nick'      => $poster.'.'.$name,
				'cb_message'   => 'A post for the moderator to delete.',
				'cb_datestamp' => time(),
			));
		}
	}

	protected function _after()
	{
		e107::getDb()->createQueryBuilder()->delete('chatbox')->whereIn('cb_id', $this->posts)->execute();
		e107::getDb()->createQueryBuilder()->delete('user')->whereIn('user_id', array_keys($this->posters))->execute();

		$this->uninstallInstalledPlugins();
	}

	public function testAModeratorDeletingPostsTakesOneOffEachPosterAndStopsAtZeroWithoutAnError()
	{
		$seed = "e107::getUser()->setData(e107::user(USERID)); \$_POST = ".var_export(array('moderate' => 1, 'delete' => array_fill_keys($this->posts, 1)), true)."; ";

		$page = $this->renderInBootedCli('e107_plugins/chatbox_menu/chat.php', $seed.$this->recordStatements());

		self::assertNoRowLeft('chatbox', 'cb_id', $this->posts, $page);
		$this->assertNoStatementRefused($page, 'e107_plugins/chatbox_menu/chat.php', 'user_chats');

		$counts = e107::getDb()->createQueryBuilder()->select('user_id', 'user_chats')->from('user')
			->whereIn('user_id', array_keys($this->posters))->fetchPairs('user_id', 'user_chats');

		foreach($this->posters as $poster => $count)
		{
			self::assertSame(max($count - 1, 0), (int) $counts[$poster], 'user '.$poster.' started at '.$count);
		}
	}
}
