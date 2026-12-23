<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * How the Import tool stores the topics and posts of a phpBB3 forum, where HTML that a member typed as text has to stay text.
 */
class import_forumTest extends \Codeception\Test\Unit
{
	use \Test\ForumRows;

	const ID = 987654;

	/** @var mixed $_E107['phpunit'] before the test: without it check_class() grants a CLI caller everything */
	private $phpunit;

	protected function _before()
	{
		$this->phpunit = isset($GLOBALS['_E107']['phpunit']) ? $GLOBALS['_E107']['phpunit'] : null;
		$GLOBALS['_E107']['phpunit'] = true;

		require_once(e_PLUGIN.'import/import_forum_class.php');
		require_once(e_PLUGIN.'import/providers/phpbb3_import_class.php');

		$this->haveForumTables();
	}

	protected function _after()
	{
		$GLOBALS['_E107']['phpunit'] = $this->phpunit;

		e107::getDb()->delete('forum', 'forum_id = '.self::ID);
		e107::getDb()->delete('forum_post', 'post_id = '.self::ID);
		e107::getDb()->delete('forum_thread', 'thread_id = '.self::ID);

		$this->dropForumRows();
	}

	public function testAPostIsStoredEncoded()
	{
		$import = new forumpost_import();
		$target = $import->getDefaults();
		$source = array(
			'post_id'         => self::ID,
			'post_text'       => "&lt;svg onload=x&gt;&lt;/svg&gt;It's&#58; [b]here[/b]&#60;i onclick=x&#62;\n[code]&lt;i&gt;[/code]",
			'topic_id'        => self::ID,
			'forum_id'        => 1,
			'post_time'       => 1600000000,
			'poster_id'       => 1,
			'post_edit_time'  => 0,
			'post_edit_user'  => 0,
			'poster_ip'       => '127.0.0.1',
			'post_attachment' => 0,
		);
		$provider = new phpbb3_import();
		$row = $provider->copyForumPostData($target, $source);
		$row['post_attachments'] = 'a:1:{s:4:"file";a:1:{i:0;s:3:"<i>";}}';

		self::assertTrue($import->saveData($row));

		$stored = e107::getDb()->retrieve('forum_post', '*', 'post_id = '.self::ID);

		self::assertSame("&lt;svg onload=x&gt;&lt;/svg&gt;It&#039;s: [b]here[/b]\n[code]&lt;i&gt;[/code]", $stored['post_entry']);
		self::assertSame($row['post_attachments'], $stored['post_attachments']);
	}

	/**
	 * @return array
	 */
	public function boardText()
	{
		return array(
			'SMF, spaces and a line break'  => array("a &nbsp;b<br />it&#039;s &lt;i&gt;", "a \xC2\xA0b\nit&#039;s &lt;i&gt;"),
			'SMF, brackets in a code block' => array('[code]$a&#91;0&#93; &lt; 1[/code]', '[code]$a[0] &lt; 1[/code]'),
			'a code block that opens one'   => array('[code]&lt;p&gt; [code] &lt;/p&gt;[/code]', '[code]&lt;p&gt; [code] &lt;/p&gt;[/code]'),
			'a code tag left open'          => array('a [code] tag, &lt;b&gt;like&lt;/b&gt; this', 'a [code] tag, &lt;b&gt;like&lt;/b&gt; this'),
		);
	}

	/**
	 * @dataProvider boardText
	 * @param string $source as the board stored it
	 * @param string $stored
	 */
	public function testAPostReadsAsItDidOnTheBoard($source, $stored)
	{
		$import = new forumpost_import();
		$row = array_merge($import->getDefaults(), array('post_id' => self::ID, 'post_entry' => $source));

		self::assertTrue($import->saveData($row));
		self::assertSame($stored, e107::getDb()->retrieve('forum_post', 'post_entry', 'post_id = '.self::ID));
	}

	public function testAPostOfPhpbb32IsReadWithoutItsXml()
	{
		$provider = new phpbb3_import();
		$text = "<r>a <B><s>[b]</s>c<e>[/b]</e></B><br/>\n<CODE><s>[code]</s>&lt;div&gt;<e>[/code]</e></CODE></r>";

		self::assertSame("a [b]c[/b]\n[code]&lt;div&gt;[/code]", $provider->convertText($text));
	}

	public function testATopicIsStoredEncoded()
	{
		$import = new forumthread_import();
		$target = $import->getDefaults();
		$source = array(
			'topic_id'                => self::ID,
			'topic_title'             => "Jo's &lt;plan&gt;",
			'forum_id'                => 1,
			'topic_views'             => 0,
			'topic_last_post_time'    => 1600000000,
			'topic_time_limit'        => 0,
			'topic_time'              => 1600000000,
			'topic_poster'            => 1,
			'topic_first_poster_name' => "o'neill",
			'topic_last_poster_id'    => 1,
			'topic_last_poster_name'  => "o'neill",
			'topic_replies'           => 0,
		);
		$provider = new phpbb3_import();

		self::assertTrue($import->saveData($provider->copyForumThreadData($target, $source)));

		$stored = e107::getDb()->retrieve('forum_thread', '*', 'thread_id = '.self::ID);

		self::assertSame('Jo&#039;s &lt;plan&gt;', $stored['thread_name']);
		self::assertSame('o&#039;neill', $stored['thread_user_anon']);
		self::assertSame('o&#039;neill', $stored['thread_lastuser_anon']);
	}

	public function testAnImportedForumCountsAtOnceInTheListOfReadableForums()
	{
		$import = new forum_import();
		$cache = e107::getCache();
		$cache->set('forum_perms', 'the list before the import', true);

		self::assertNotFalse($cache->retrieve('forum_perms', false, true));
		self::assertTrue($import->saveData(array_merge($import->getDefaults(), array('forum_id' => self::ID, 'forum_name' => 'Imported', 'forum_description' => ''))));
		self::assertFalse($cache->retrieve('forum_perms', false, true));
	}
}
