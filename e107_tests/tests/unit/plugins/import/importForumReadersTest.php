<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

require_once(__DIR__.'/import_source_tables.php');

/**
 * Who may read an imported forum, and which topics and posts of the source come over.
 */
class importForumReadersTest extends \Codeception\Test\Unit
{
	use import_source_tables;

	protected function _before()
	{
		require_once(e_PLUGIN.'import/import_forum_class.php');
		require_once(e_PLUGIN.'import/providers/phpbb3_import_class.php');
		require_once(e_PLUGIN.'import/providers/smf_import_class.php');

		e107::lan('import', true);
		e107::getMessage()->reset();
	}

	protected function _after()
	{
		$this->dropSource();
		e107::getMessage()->reset();
	}

	/** @return string the warnings shown on the import page */
	private function warnings()
	{
		return implode("\n", (array) e107::getMessage()->get(E_MESSAGE_WARNING, 'default', true));
	}

	/** @param array[] $forums forum_id, forum_type, forum_password */
	private function haveForumsOfPhpbb(array $forums)
	{
		$this->haveSource('forums', 'forum_id forum_type forum_password parent_id forum_name forum_desc forum_topics forum_posts forum_last_poster_id forum_last_poster_name forum_last_post_time', $forums);
	}

	public function testAForumOfPhpbbIsOpenToThoseWhoCouldReadItThere()
	{
		$this->haveForumsOfPhpbb(array(
			array(1, 0, ''), array(2, 1, ''), array(3, 1, ''), array(4, 1, ''), array(5, 1, 'secret'), array(6, 1, ''), array(7, 1, ''), array(8, 1, ''),
		));
		$this->haveSource('acl_options', 'auth_option_id auth_option', array(array(1, 'f_list'), array(2, 'f_read'), array(3, 'f_post')));
		$this->haveSource('acl_roles_data', 'role_id auth_option_id auth_setting', array(array(17, 1, 1), array(17, 2, 1), array(16, 1, 0), array(16, 2, 0)));
		$this->haveSource('groups', 'group_id group_type group_name', array(array(1, 3, 'GUESTS'), array(2, 3, 'REGISTERED'), array(5, 3, 'ADMINISTRATORS'), array(9, 0, 'REGISTERED')));
		$this->haveSource('user_group', 'group_id user_id user_pending', array(array(1, 1, 0), array(2, 2, 0), array(9, 1, 1)));
		$this->haveSource('acl_groups', 'group_id forum_id auth_option_id auth_role_id auth_setting', array(
			array(1, 1, 1, 0, 1), array(2, 1, 1, 0, 1),
			array(1, 2, 0, 17, 0), array(2, 2, 0, 17, 0),
			array(2, 3, 0, 17, 0),
			array(5, 4, 0, 17, 0), array(9, 4, 0, 17, 0),
			array(1, 5, 0, 17, 0), array(2, 5, 0, 17, 0),
			array(1, 6, 0, 17, 0), array(2, 6, 0, 17, 0),
			array(1, 7, 1, 0, 1), array(2, 7, 1, 0, 1),
			array(2, 8, 0, 17, 0), array(2, 8, 2, 0, 0),
		));
		$this->haveSource('acl_users', 'user_id forum_id auth_option_id auth_role_id auth_setting', array(array(1, 6, 0, 16, 0), array(2, 4, 0, 17, 0)));

		$classes = array();

		foreach($this->import(new phpbb3_import(), 'forum', new forum_import()) as $forum)
		{
			$classes[$forum['forum_id']] = (int) $forum['forum_class'];
		}

		self::assertSame(array(
			1 => e_UC_PUBLIC,
			2 => e_UC_PUBLIC,
			3 => e_UC_MEMBER,
			4 => e_UC_MAINADMIN,
			5 => e_UC_MAINADMIN,
			6 => e_UC_MEMBER,
			7 => e_UC_MAINADMIN,
			8 => e_UC_MAINADMIN,
		), $classes);
		self::assertStringContainsString(str_replace('[x]', '4', LAN_CONVERT_75), $this->warnings());
	}

	public function testAForumIsForMainAdministratorsWhenItsReadersArentKnown()
	{
		$this->haveForumsOfPhpbb(array(array(1, 0, ''), array(2, 1, '')));

		foreach($this->import(new phpbb3_import(), 'forum', new forum_import()) as $forum)
		{
			self::assertEquals(e_UC_MAINADMIN, $forum['forum_class']);
		}

		self::assertStringContainsString(str_replace('[x]', '2', LAN_CONVERT_75), $this->warnings());
	}

	/** @return array the ending of the column that says whether phpBB shows a topic or post */
	public function visibilityColumns()
	{
		return array('phpBB 3.0' => array('approved'), 'phpBB 3.1 and later' => array('visibility'));
	}

	/**
	 * @dataProvider visibilityColumns
	 * @param string $column
	 */
	public function testOnlyTopicsAndPostsThatPhpbbShowsComeOver($column)
	{
		$this->haveSource('attachments', 'post_msg_id in_message physical_filename real_filename');
		$this->haveSource('topics', "topic_id topic_{$column} topic_moved_id forum_id topic_title topic_views topic_last_post_time topic_time_limit topic_time topic_poster topic_first_poster_name topic_last_poster_id topic_last_poster_name topic_replies",
			array(array(1, 1, 0), array(2, 0, 0), array(3, 2, 0), array(7, 1, 2)));
		$this->haveSource('posts', "post_id topic_id post_{$column} forum_id post_text post_time poster_id post_edit_time post_edit_user poster_ip post_attachment",
			array(array(1, 1, 1), array(2, 1, 0), array(3, 1, 2), array(4, 2, 1), array(5, 1, 3), array(6, 1, 1)));

		self::assertEquals(array(1), array_column($this->import(new phpbb3_import(), 'forumthread', new forumthread_import()), 'thread_id'));
		self::assertStringContainsString(str_replace(array('[x]', '[y]'), array('2', 'forumthread'), LAN_CONVERT_76), $this->warnings());

		self::assertEquals(array(1, 6), array_column($this->import(new phpbb3_import(), 'forumpost', new forumpost_import()), 'post_id'));
		self::assertStringContainsString(str_replace(array('[x]', '[y]'), array('4', 'forumpost'), LAN_CONVERT_76), $this->warnings());
	}

	public function testNothingIsSaidWhenEverythingComesOver()
	{
		$this->haveSource('topics', 'topic_id topic_visibility topic_moved_id forum_id topic_title topic_views topic_last_post_time topic_time_limit topic_time topic_poster topic_first_poster_name topic_last_poster_id topic_last_poster_name topic_replies',
			array(array(1, 1, 0), array(2, 1, 0)));

		self::assertCount(2, $this->import(new phpbb3_import(), 'forumthread', new forumthread_import()));
		self::assertSame('', $this->warnings());
	}

	public function testABoardOfSmfIsForMembersOnlyWhenItWasOpenToThemThere()
	{
		$this->haveSource('messages', 'id_msg id_member poster_name poster_time');
		$this->haveSource('boards', 'id_board member_groups deny_member_groups name description id_parent child_level num_topics num_posts id_last_msg board_order', array(
			array(1, '-1,0'), array(2, '0,4'), array(3, '1'), array(4, ''), array(5, '-1,0,2', '-1,0'), array(6, '-1,2'), array(7, '10,20'),
		));

		$classes = array();

		foreach($this->import(new smf_import(), 'forum', new forum_import()) as $forum)
		{
			$classes[$forum['forum_id']] = (int) $forum['forum_class'];
		}

		self::assertSame(array(
			1 => e_UC_MEMBER,
			2 => e_UC_MEMBER,
			3 => e_UC_MAINADMIN,
			4 => e_UC_MAINADMIN,
			5 => e_UC_MAINADMIN,
			6 => e_UC_MEMBER,
			7 => e_UC_MAINADMIN,
		), $classes);
		self::assertStringContainsString(str_replace('[x]', '4', LAN_CONVERT_75), $this->warnings());
	}

	public function testOnlyTopicsAndPostsThatSmfShowsComeOver()
	{
		$this->haveSource('attachments', 'id_attach id_msg approved filename fileext size', array(array(1, 1, 0, 'held.png', 'png', 1)));
		$this->haveSource('topics', 'id_topic approved id_first_msg id_last_msg id_board num_views locked id_sticky id_member_started num_replies', array(array(1, 1, 1, 2), array(2, 0, 3, 3)));
		$this->haveSource('messages', 'id_msg id_topic approved id_board subject body poster_time id_member modified_time post_edit_user poster_ip poster_name', array(
			array(1, 1, 1), array(2, 1, 0), array(3, 2, 1), array(4, 1, 1),
		));

		self::assertEquals(array(1), array_column($this->import(new smf_import(), 'forumthread', new forumthread_import()), 'thread_id'));
		self::assertStringContainsString(str_replace(array('[x]', '[y]'), array('1', 'forumthread'), LAN_CONVERT_76), $this->warnings());

		$posts = $this->import(new smf_import(), 'forumpost', new forumpost_import());

		self::assertEquals(array(1, 4), array_column($posts, 'post_id'));
		self::assertNull($posts[0]['post_attachments']);
		self::assertStringContainsString(str_replace(array('[x]', '[y]'), array('2', 'forumpost'), LAN_CONVERT_76), $this->warnings());
	}
}
