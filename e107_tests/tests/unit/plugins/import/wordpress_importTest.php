<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

class wordpress_importTest extends \Codeception\Test\Unit
{
	/** @var array */
	private $postBefore;

	protected function _before()
	{
		require_once(e_PLUGIN.'import/providers/wordpress_import_class.php');

		$this->postBefore = $_POST;
	}

	protected function _after()
	{
		$_POST = $this->postBefore;
	}

	/**
	 * The options page is opened by a GET, so nothing is posted; PHP 8.2 and later deprecate assigning an undeclared property.
	 */
	public function testOpeningTheImportOptionsRaisesNothing()
	{
		$_POST = array();
		$raised = array();

		set_error_handler(function ($severity, $message) use (&$raised)
		{
			if(!(error_reporting() & $severity))
			{
				return false;
			}

			$raised[] = $message;

			return true;
		});

		try
		{
			(new wordpress_import())->init();
		}
		finally
		{
			restore_error_handler();
		}

		self::assertSame(array(), $raised);
	}

	public function testTheNewsAuthorOverrideReplacesThePostsAuthor()
	{
		self::assertSame(7, $this->importNews(array('news_author' => '7'))['news_author']);
	}

	public function testNoNewsAuthorOverrideKeepsThePostsAuthor()
	{
		self::assertSame('3', $this->importNews(array('news_author' => '0'))['news_author']);
	}

	public function testAnAdministratorOfTheOtherSiteBecomesOneAndAnEditorDoesNot()
	{
		self::assertSame(1, $this->importedAdministrator(array('administrator' => '1')));
		self::assertSame(0, $this->importedAdministrator(array('editor' => '1', 'administrator' => '')));
	}

	public function testARoleWithAnObjectMakesNobodyAnAdministratorAndTheObjectIsNotBuilt()
	{
		\Test\CountedObject::$built = 0;

		self::assertSame(0, @$this->importedAdministrator(array('administrator' => '1', 'held' => new \Test\CountedObject())));
		self::assertSame(0, \Test\CountedObject::$built);
	}

	/**
	 * @param array $role as WordPress stores it for the account
	 * @return int user_admin of the imported account
	 */
	private function importedAdministrator(array $role)
	{
		$names = array('ID', 'user_nicename', 'user_login', 'user_pass', 'user_email', 'user_hideemail', 'user_registered', 'user_lastvisit', 'firstname', 'lastname', 'user_ban', 'display_name', 'user_sess', 'user_signature', 'user_image', 'user_currentvisit', 'user_lastpost', 'user_chats', 'user_comments', 'user_ip', 'user_prefs', 'user_visits', 'user_class', 'user_perms', 'user_language', 'user_country', 'user_location', 'user_aim', 'user_icq', 'user_yahoo', 'user_msn', 'user_url', 'user_birthday', 'user_timezone');
		$source = array('admin' => serialize($role)) + array_fill_keys($names, '');
		$target = array();

		(new wordpress_import())->copyUserData($target, $source);

		return $target['user_admin'];
	}

	/**
	 * news_allow_comments 1 means comments are closed.
	 *
	 * @see https://github.com/e107inc/e107/issues/6804
	 */
	public function testANewsItemTakesCommentsWhereThePostDid()
	{
		self::assertSame(0, $this->importNews(array(), array('comment_status' => 'open'))['news_allow_comments'],
			'A post open to comments becomes a news item open to comments.');
		self::assertSame(1, $this->importNews(array(), array('comment_status' => 'closed'))['news_allow_comments'],
			'A post closed to comments becomes a news item closed to comments.');
	}

	/**
	 * page_comment_flag reads the other way round from news_allow_comments: 1 means comments are on.
	 */
	public function testAPageTakesCommentsWhereThePostDid()
	{
		$wordpress = new wordpress_import();

		foreach(array('open' => 1, 'closed' => 0) as $commentStatus => $flag)
		{
			$target = array();
			$source = $this->wordpressPost(array('comment_status' => $commentStatus));

			$wordpress->copyPageData($target, $source);

			self::assertSame($flag, $target['page_comment_flag'], 'A post '.$commentStatus.' to comments.');
		}
	}

	public function testOnlyAPublishedPostBecomesPublicNews()
	{
		self::assertSame(e_UC_PUBLIC, $this->importNews(array())['news_class']);

		foreach(array('private', 'pending', 'future', 'draft', 'inherit', 'a-status-of-a-plugin') as $status)
		{
			self::assertSame(e_UC_NOBODY, $this->importNews(array(), array('post_status' => $status))['news_class'], $status);
		}

		self::assertSame(e_UC_NOBODY, $this->importNews(array(), array('post_password' => 'secret'))['news_class'],
			'News has no password of its own.');
	}

	public function testOnlyAPublishedPageBecomesPublic()
	{
		$wordpress = new wordpress_import();

		foreach(array('private', 'pending', 'future', 'draft', 'a-status-of-a-plugin') as $status)
		{
			$target = array();
			$source = $this->wordpressPost(array('post_status' => $status));
			$wordpress->copyPageData($target, $source);

			self::assertSame(e_UC_ADMIN, $target['page_class'], $status);
		}

		$target = array();
		$source = $this->wordpressPost(array('post_password' => 'secret'));
		$wordpress->copyPageData($target, $source);

		self::assertArrayNotHasKey('page_class', $target);
		self::assertSame('secret', $target['page_password']);
	}

	/**
	 * Maps a WordPress post to a news row the way an import run does, after the configuration form posted $form.
	 *
	 * @return array
	 */
	private function importNews(array $form, array $post = array())
	{
		$_POST = $form + array('news_author' => '0');
		$wordpress = new wordpress_import();
		$wordpress->init();

		$target = array();
		$source = $this->wordpressPost($post);

		$wordpress->copyNewsData($target, $source);

		return $target;
	}

	/**
	 * @param array $columns the columns of the wp_posts row that differ from a published post open to comments
	 * @return array
	 */
	private function wordpressPost(array $columns)
	{
		return array_merge(array(
			'post_author'    => '3',
			'post_date'      => '2012-01-25 04:11:22',
			'post_content'   => 'Body',
			'post_title'     => 'Title',
			'post_excerpt'   => '',
			'post_status'    => 'publish',
			'comment_status' => 'open',
			'post_name'      => 'title',
			'post_password'  => '',
			'comment_count'  => '0',
		), $columns);
	}
}
