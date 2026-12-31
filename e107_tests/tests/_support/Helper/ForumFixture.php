<?php

namespace Helper;

/**
 * A forum to test against.
 *
 * The forum plugin has never had a test, and standing one up is not a matter of
 * creating its tables. Every front-end page gates on e107::isInstalled('forum'),
 * so the plugin has to be installed rather than merely present, and the shape of
 * the data matters as much as its existence:
 *
 *  - _getForumPermList() only grants permission on a forum whose forum_parent is
 *    not 0 AND whose parent row passes the same class test. A forum seeded at the
 *    top level grants nobody anything, which would make every "X cannot do Y"
 *    assertion in the suite pass without exercising anything.
 *  - forum.forum_moderators is a tinyint, so it is one userclass id and it must
 *    be under 256. A stored 0 does not mean "admins"; forumGetMods() only takes
 *    the admin branch for e_UC_ADMIN or an empty string, so 0 resolves to
 *    userclass 0, which is Everyone.
 *  - The two forums need DIFFERENT moderator classes, or a test that a moderator
 *    of one cannot act on the other has nothing to detect.
 *
 * Anything needing the application itself (installing the plugin, writing a
 * preference, clearing a cache) goes through a probe file dropped into the
 * docroot for the duration, the same shape 0020, 0022 and 0023 use. Rows go in
 * through haveInDatabase so the Db module removes them after each test.
 */
class ForumFixture extends AppFixture
{
	const PROBE_FILE = 'e107_tests_forum_fixture_probe.php';

	/** Under 256, and clear of e107's own reserved range at the top. */
	const CLASS_MOD_A = 200;
	const CLASS_MOD_B = 201;

	/** e_UC_ADMIN */
	const CLASS_ADMINS = 254;

	/** Members can log in with this. */
	const MEMBER_PASS = 'Password1234';

	/** @var bool */
	private $probeWritten = false;

	/** @var bool */
	private $pluginInstalled = false;

	/** @var array[] per plugin ('' for the core), what each preference set through {@see ForumFixture::havePluginPrefUntilAfter()} was before this test */
	private $prefsWere = array();

	// -----------------------------------------------------------------
	// the probe
	// -----------------------------------------------------------------

	public function haveForumProbe()
	{
		if ($this->probeWritten && !AppFileRegistry::wasReaped(self::PROBE_FILE))
		{
			return;
		}

		$this->app()->writeAppFile(self::PROBE_FILE, $this->probeSource());
		$this->probeWritten = true;
	}

	public function dropForumProbe()
	{
		if (!$this->probeWritten)
		{
			return;
		}

		$this->app()->deleteAppFile(self::PROBE_FILE);
		$this->probeWritten = false;
	}

	/**
	 * @param string $query
	 * @return string probe output
	 */
	private function probe($query)
	{
		$this->haveForumProbe();

		$browser = $this->browser();
		$browser->amOnPage('/'.self::PROBE_FILE.'?'.ProbeGuard::query().'&'.$query);

		$body = $browser->grabPageSource();

		if (strpos($body, 'PROBE_OK') === false)
		{
			throw new \RuntimeException('Forum fixture probe failed for "'.$query.'": '.trim(strip_tags($body)));
		}

		return $body;
	}

	// -----------------------------------------------------------------
	// application state
	// -----------------------------------------------------------------

	/**
	 * Install the plugin properly rather than just creating its tables: the
	 * front-end pages gate on the plug_installed preference, and postDelete()
	 * touches user_extended columns that come from the plugin's extendedFields
	 * rather than from forum_sql.php.
	 *
	 * Once per suite. It creates four tables with FULLTEXT indexes, a userclass
	 * and two extended fields, which is far too much to repeat per test.
	 */
	public function haveForumPluginInstalled()
	{
		if ($this->pluginInstalled)
		{
			return;
		}

		$this->probe('act=install');
		$this->pluginInstalled = true;
	}

	public function dropForumPlugin()
	{
		$this->probe('act=uninstall');
		$this->pluginInstalled = false;
	}

	/**
	 * Pin csrf_enforce for the duration of a test.
	 *
	 * Not optional. 0023's teardown removes the preference, and it is the highest
	 * numbered Cest with shuffle off, so anything after it inherits an unset
	 * value. Unset resolves to the recommended mode, which reads no token and
	 * wants a Sec-Fetch-Site header PhpBrowser never sends.
	 *
	 * @param int|string $mode a csrf_enforce value, or 'default' to remove it
	 */
	public function haveForumCsrfMode($mode)
	{
		$this->probe('act=mode&m='.urlencode($mode));
	}

	/**
	 * Empty the forum's report throttle, which is scoped per reporter and gives
	 * every guest one shared bucket, so a report left by an earlier test would
	 * otherwise refuse the next one.
	 */
	public function resetForumReportThrottle()
	{
		$this->probe('act=reports');
	}

	/**
	 * The permission list is cached under C_forum_perms_*, keyed on the language
	 * and the caller's userclass list. PrefCacheReset only sweeps S_Config_*, so
	 * rows seeded after a page load would otherwise stay invisible.
	 *
	 * Call after changing a forum's class columns or a user's classes.
	 */
	public function purgeForumPermCache()
	{
		$this->probe('act=purge');
	}

	/**
	 * Empty the mailer's queue tables.
	 *
	 * e107MailManager writes them itself, so the Db module never learns of the
	 * rows and they outlive the test that caused them. Anything counting
	 * recipients has to start from nothing.
	 */
	public function resetForumMailQueue()
	{
		$this->probe('act=mailreset');
	}

	/**
	 * Write a core preference for this test alone; {@see ForumFixture::restoreSitePrefs()}, called from the Cest's own teardown, puts back what it was before the test's first change.
	 *
	 * @param string $name
	 * @param string|int|array|null $value null removes it
	 * @return void
	 */
	public function haveSitePrefUntilAfter($name, $value)
	{
		$this->havePluginPrefUntilAfter('', $name, $value);
	}

	/**
	 * Write one setting of a plugin's config for this test alone; {@see ForumFixture::restoreSitePrefs()}, called from the Cest's own teardown, puts back what it was before the test's first change.
	 *
	 * @param string $plugin plugin folder name; empty for the core preferences
	 * @param string $name
	 * @param string|int|array|null $value null removes it
	 * @return void
	 */
	public function havePluginPrefUntilAfter($plugin, $name, $value)
	{
		$was = $this->havePluginPref($plugin, $name, $value);

		if (!isset($this->prefsWere[$plugin]) || !array_key_exists($name, $this->prefsWere[$plugin]))
		{
			$this->prefsWere[$plugin][$name] = $was;
		}
	}

	/**
	 * Store the parent domain of the suite's own address as the Site URL, so that every request arrives on a subdomain of it, until {@see ForumFixture::restoreSitePrefs()}.
	 *
	 * @return string the Site URL
	 */
	public function haveSiteUrlOnTheParentDomain()
	{
		$host = parse_url((string) $this->getModule('PhpBrowser')->_getConfig('url'), PHP_URL_HOST);
		$siteUrl = 'http://'.substr($host, strpos($host, '.') + 1).'/';

		$this->haveSitePrefUntilAfter('siteurl', $siteUrl);

		return $siteUrl;
	}

	/**
	 * Put back every preference {@see ForumFixture::havePluginPrefUntilAfter()} changed in this test.
	 *
	 * @return void
	 */
	public function restoreSitePrefs()
	{
		foreach ($this->prefsWere as $plugin => $prefs)
		{
			foreach ($prefs as $name => $was)
			{
				$this->havePluginPref($plugin, $name, $was === '' ? null : $was);
			}
		}

		$this->prefsWere = array();
	}

	/**
	 * Write a core preference, or remove it when $value is null, and hand back
	 * the value it replaced so the caller can put it back.
	 *
	 * A name under url_config/ also clears the router's compiled rule cache,
	 * without which the next request would go on assembling URLs through the
	 * profile the site was on before the call.
	 *
	 * @param string $name
	 * @param string|int|array|null $value
	 * @return string|array the replaced value, empty when the pref was unset
	 */
	public function haveSitePref($name, $value = null)
	{
		return $this->havePluginPref('', $name, $value);
	}

	/**
	 * Write one setting of a plugin's config, or remove it when $value is null,
	 * leaving the rest of the config as it was, and hand back the value it
	 * replaced. {@see ForumFixture::havePluginPrefs()} replaces all of them.
	 *
	 * @param string $plugin plugin folder name; empty for the core preferences
	 * @param string $name
	 * @param string|int|array|null $value
	 * @return string|array the replaced value, empty when the setting was unset
	 */
	public function havePluginPref($plugin, $name, $value = null)
	{
		$body = $this->probe('act=pref&plugin='.urlencode($plugin).'&name='.urlencode($name)
			.(is_array($value) ? '&json='.urlencode(json_encode($value)) : '&value='.urlencode($value === null ? '' : (string) $value)));

		if(preg_match('/^PROBE_PREF_WAS_JSON (.*)$/m', $body, $matches))
		{
			return json_decode($matches[1], true);
		}

		return preg_match('/^PROBE_PREF_WAS (.*)$/m', $body, $matches) ? $matches[1] : '';
	}

	/**
	 * Replace a plugin's preferences with $values.
	 *
	 * A plugin config is one serialised row rather than a column per setting,
	 * so it cannot be seeded through haveInDatabase, and several plugins build
	 * their own defaults on first read in ways that a test has no business
	 * relying on.
	 *
	 * @param string $plugin plugin folder name
	 * @param array $values
	 */
	public function havePluginPrefs($plugin, array $values)
	{
		$this->probe('act=plugpref&plugin='.urlencode($plugin)
			.'&payload='.urlencode(json_encode($values)));
	}

	/**
	 * The active front theme's directory, relative to the app root.
	 *
	 * Asked of the running site rather than named here. The suite installs more
	 * than once and the last install decides the theme, so a fixture that wrote
	 * a template into a directory named at authoring time would land where the
	 * application never looks, and every assertion about the rendered page would
	 * then pass for want of a page.
	 *
	 * @return string with a trailing slash
	 */
	public function grabActiveThemeDir()
	{
		$body = $this->probe('act=theme');

		if (!preg_match('~THEME_DIR=(\S+)~', $body, $m))
		{
			throw new \RuntimeException('Fixture did not report the active theme: '.trim(strip_tags($body)));
		}

		return ltrim($m[1], './');
	}

	/**
	 * Put the mailer in dry run, so nothing is handed to a transport.
	 *
	 * A belt for the queue: above five recipients e107MailManager writes rows
	 * and stops, but a fix that wrongly narrowed the list to five or fewer would
	 * take the immediate branch instead and attempt a real send from a container
	 * with no sendmail. mail_log_options is "logEnable,add_email"; 1 logs and
	 * returns success without sending.
	 *
	 * @param bool $on
	 */
	public function haveForumMailDryRun($on = true)
	{
		$this->haveSitePref('mail_log_options', $on ? '1,1' : null);
	}

	// -----------------------------------------------------------------
	// rows
	// -----------------------------------------------------------------

	/**
	 * A category, two forums under it with different moderator classes, and a
	 * thread with an opening post in each.
	 *
	 * @return array ids, keyed category/forumA/forumB/threadA/threadB/postA/postB
	 */
	public function haveForumStructure()
	{
		$db = $this->db();
		$now = time();

		$category = $db->haveInDatabase('e107_forum', array(
			'forum_name' => 'Fixture Category', 'forum_description' => 'fixture',
			'forum_parent' => 0, 'forum_sub' => 0, 'forum_moderators' => 0,
			'forum_class' => 0, 'forum_postclass' => 0, 'forum_threadclass' => 0,
			'forum_order' => 1, 'forum_sef' => 'fixture-category', 'forum_datestamp' => $now,
		));

		$forumA = $this->haveForum('Fixture Forum A', 'fixture-forum-a', $category, self::CLASS_MOD_A, 1);
		$forumB = $this->haveForum('Fixture Forum B', 'fixture-forum-b', $category, self::CLASS_MOD_B, 2);

		$threadA = $this->haveForumThread('Fixture Thread A', $forumA, 1);
		$threadB = $this->haveForumThread('Fixture Thread B', $forumB, 1);

		return array(
			'category' => $category,
			'forumA'   => $forumA,
			'forumB'   => $forumB,
			'threadA'  => $threadA,
			'threadB'  => $threadB,
			'postA'    => $this->haveForumPost('Opening post in A', $threadA, $forumA, 1),
			'postB'    => $this->haveForumPost('Opening post in B', $threadB, $forumB, 1),
		);
	}

	/**
	 * @param string $name
	 * @param string $sef must be unique; forum_sef carries a unique key
	 * @param int $parent must not be 0, see the class docblock
	 * @param int $moderatorClass
	 * @param int $order
	 * @param int $viewClass 0 is e_UC_PUBLIC
	 * @param int|null $postClass who may reply; null takes $viewClass
	 * @param int|null $threadClass who may start a thread; null takes $viewClass
	 * @param int $sub the forum a sub-forum hangs under, with $parent its category; 0 for a forum
	 * @return int forum id
	 */
	public function haveForum($name, $sef, $parent, $moderatorClass, $order = 1, $viewClass = 0, $postClass = null, $threadClass = null, $sub = 0)
	{
		return $this->db()->haveInDatabase('e107_forum', array(
			'forum_name' => $name, 'forum_description' => 'fixture',
			'forum_parent' => $parent, 'forum_sub' => (int) $sub,
			'forum_moderators' => $moderatorClass,
			'forum_class' => $viewClass,
			'forum_postclass' => $postClass === null ? $viewClass : $postClass,
			'forum_threadclass' => $threadClass === null ? $viewClass : $threadClass,
			'forum_order' => $order, 'forum_sef' => $sef, 'forum_datestamp' => time(),
		));
	}

	/**
	 * @param string $name
	 * @param int $forumId
	 * @param int $userId
	 * @param int $active 0 locks the thread
	 * @param int|null $datestamp when the thread was started
	 * @param int|null $lastpost when it was last posted in; defaults to $datestamp
	 * @param int|null $id the thread's id, or null for the next one
	 * @return int thread id
	 */
	public function haveForumThread($name, $forumId, $userId, $active = 1, $datestamp = null, $lastpost = null, $id = null)
	{
		// Backdated, because e107's flood check compares the newest
		// thread_datestamp against now (forum_post.php:1152). A fixture stamped
		// "just now" makes every reply the test then tries to post look like
		// flooding, and it is refused with nothing written.
		$started = $datestamp === null ? time() - 3600 : (int) $datestamp;
		$latest = $lastpost === null ? $started : (int) $lastpost;

		$row = array(
			'thread_name' => $name, 'thread_forum_id' => $forumId,
			'thread_active' => $active, 'thread_sticky' => 0,
			'thread_datestamp' => $started, 'thread_lastpost' => $latest,
			'thread_user' => $userId, 'thread_lastuser' => $userId,
			'thread_total_replies' => 0, 'thread_views' => 0,
		);

		if ($id !== null)
		{
			$row['thread_id'] = (int) $id;
		}

		return $this->db()->haveInDatabase('e107_forum_thread', $row);
	}

	/**
	 * @param string $entry
	 * @param int $threadId
	 * @param int $forumId
	 * @param int $userId 0 makes it an anonymous post, which is what an
	 *                    unauthenticated caller's USERID compares equal to
	 * @param string|null $attachments serialised post_attachments
	 * @param int|null $id the post's id, or null for the next one
	 * @return int post id
	 */
	public function haveForumPost($entry, $threadId, $forumId, $userId, $attachments = null, $id = null)
	{
		$row = array(
			'post_entry' => $entry, 'post_thread' => $threadId, 'post_forum' => $forumId,
			'post_status' => 0, 'post_datestamp' => time() - 3600,
			'post_user' => $userId, 'post_ip' => '127.0.0.1',
		);

		if ($userId === 0)
		{
			$row['post_user_anon'] = 'Fixture Guest';
		}

		if ($attachments !== null)
		{
			$row['post_attachments'] = $attachments;
		}

		if ($id !== null)
		{
			$row['post_id'] = (int) $id;
		}

		return $this->db()->haveInDatabase('e107_forum_post', $row);
	}

	/**
	 * Subscribe a user to a thread, as the track button does.
	 *
	 * forum_track carries no record of the forum a subscription was taken out
	 * in, which is the whole of why delivery has to reach the forum for itself.
	 *
	 * @param int $userId may name a user who no longer exists
	 * @param int $threadId
	 */
	public function haveForumSubscriber($userId, $threadId)
	{
		$this->db()->haveInDatabase('e107_forum_track', array(
			'track_userid' => (int) $userId, 'track_thread' => (int) $threadId,
		));
	}

	/**
	 * @param int $id under 256
	 * @param string $name
	 * @param int $parent the class this one sits under; 0 is e_UC_PUBLIC
	 * @param string|null $accum userclass_accum, the ancestors a member of this
	 *                    class also holds; defaults to the class itself
	 * @return int the same id, for readability at the call site
	 */
	public function haveUserClass($id, $name, $parent = 0, $accum = null)
	{
		$this->db()->haveInDatabase('e107_userclass_classes', array(
			'userclass_id' => $id, 'userclass_name' => $name,
			'userclass_description' => 'fixture', 'userclass_editclass' => 254,
			'userclass_parent' => (int) $parent,
			'userclass_accum' => $accum === null ? (string) $id : $accum,
			'userclass_visibility' => 254, 'userclass_type' => 0,
			'userclass_icon' => '', 'userclass_perms' => '',
		));

		return $id;
	}

	/**
	 * A member who can actually sign in with {@see ForumFixture::MEMBER_PASS}.
	 *
	 * @param string $name login name, also the display name
	 * @param string $classes comma separated userclass ids; 253 is e_UC_MEMBER
	 * @param int|null $join when the account was created; defaults to now
	 * @param int $ban 0 is a clear account; 3 is USER_EMAIL_BOUNCED
	 * @return int user id
	 */
	public function haveForumMember($name, $classes = '253', $join = null, $ban = 0)
	{
		return $this->db()->haveInDatabase('e107_user', array(
			'user_name' => $name, 'user_loginname' => $name, 'user_login' => $name,
			'user_password' => \Test\Password::hash(self::MEMBER_PASS),
			'user_email' => $name.'@example.com',
			'user_join' => $join === null ? time() : (int) $join,
			'user_ban' => (int) $ban,
			// A visit that ended yesterday, so USERLV lands there rather than on
			// the moment of signing in. e_user::updateVisit() moves currentvisit
			// into lastvisit when the stored one is over an hour old, and stamps
			// lastvisit with *now* when it finds a zero, which would make every
			// fixture row older than the member's "last visit" and empty out
			// anything the plugin counts as new.
			'user_lastvisit' => time() - 86400, 'user_currentvisit' => time() - 86400,
			'user_class' => $classes,
			// Not an admin, and no perms. getperms('0') short-circuits every
			// MODERATOR test, so an admin would mask the bug under test.
			'user_admin' => 0, 'user_perms' => '',
			'user_prefs' => '', 'user_signature' => '', 'user_realm' => '', 'user_xup' => '',
		));
	}

	/**
	 * Recount a thread's replies through the plugin's own routine.
	 *
	 * Reached from the probe because its only caller is the split-topic branch
	 * of forum_post.php, which needs an editor and a form to get to; what is
	 * worth pinning is the count it leaves behind.
	 *
	 * @param int $threadId
	 */
	public function recountForumThread($threadId)
	{
		$this->probe('act=counts&thread='.(int) $threadId);
	}

	/**
	 * The thread ids forum.php?new would list for whoever holds the session.
	 *
	 * Asked of the query rather than read off the page, because the page hands
	 * thread rows to a template built for forum rows (forum.php:170) and so
	 * prints none of their names. That is a separate defect and not one this
	 * fixture can paper over; what is testable here is which rows the caller is
	 * offered, which is the whole of the permission question.
	 *
	 * @return int[]
	 */
	public function grabForumNewThreadIds()
	{
		$body = $this->probe('act=newlist');

		if (!preg_match('/NEW_THREADS=([^\r\n]*)/', $body, $m))
		{
			throw new \RuntimeException('Fixture did not report a thread list: '.trim(strip_tags($body)));
		}

		return array_values(array_filter(array_map('intval', explode(',', trim($m[1])))));
	}

	/**
	 * Mark threads read for a member, the way threadMarkAsRead() does.
	 *
	 * Call it after signing in, never before: the plugin's own login handler
	 * (e_event.php) empties this column on every login, so a value seeded first
	 * is gone by the time the page under test runs.
	 *
	 * Written through the probe rather than haveInDatabase because a member may
	 * or may not have a user_extended row by then, and an insert on top of an
	 * existing one collides on the primary key.
	 *
	 * @param int $userId
	 * @param int[] $threadIds
	 */
	public function haveForumThreadsRead($userId, array $threadIds)
	{
		$this->probe('act=viewed&uid='.(int) $userId.'&list='.urlencode(implode(',', array_map('intval', $threadIds))));
	}

	/**
	 * Create a member's attachment directory, as their first upload would.
	 *
	 * The traversal only resolves when it does exist: the operating system
	 * walks `user_000002/../..` component by component, so with no such
	 * directory the unlink fails for a reason that has nothing to do with the
	 * defect. A test that skipped this would report the bug as absent.
	 *
	 * @param int $userId
	 * @return string path relative to the app root, with a trailing slash
	 */
	public function haveForumAttachmentDir($userId)
	{
		$body = $this->probe('act=attachdir&uid='.(int) $userId);

		if (!preg_match('~ATTACH_DIR=(\S+)~', $body, $m))
		{
			throw new \RuntimeException('Fixture did not report an attachment path: '.trim(strip_tags($body)));
		}

		return ltrim($m[1], './');
	}

	/**
	 * Whether a file is in a member's attachment directory, asked of the disk.
	 *
	 * Not asked over HTTP. The forum covers that directory with a deny rule, so
	 * a request for an attachment answers 403 whether the file is there or not,
	 * and a test that read existence off a status code would be measuring the
	 * deny rule rather than the delete it means to pin.
	 *
	 * @param int $userId
	 * @param string $file name inside the member's attachment directory
	 * @return bool
	 */
	public function grabForumAttachmentExists($userId, $file)
	{
		$body = $this->probe('act=attachfile&uid='.(int) $userId.'&file='.urlencode($file));

		if (!preg_match('~ATTACH_FILE=([01])~', $body, $m))
		{
			throw new \RuntimeException('Fixture did not report an attachment file: '.trim(strip_tags($body)));
		}

		return $m[1] === '1';
	}

	/**
	 * A post whose post_attachments is written through e107's own serialiser,
	 * so the stored value has exactly the shape the application produces.
	 *
	 * @param string $entry post body
	 * @param int $threadId
	 * @param int $forumId
	 * @param int $userId
	 * @param array $attachments e.g. array('file' => array('note.txt'))
	 * @return int post id
	 */
	public function haveForumPostWithAttachments($entry, $threadId, $forumId, $userId, array $attachments)
	{
		$body = $this->probe('act=attachpost'
			.'&entry='.urlencode($entry)
			.'&thread='.(int) $threadId
			.'&forum='.(int) $forumId
			.'&user='.(int) $userId
			.'&payload='.urlencode(json_encode($attachments)));

		if (!preg_match('/POST_ID=(\d+)/', $body, $m))
		{
			throw new \RuntimeException('Fixture did not report a post id: '.trim(strip_tags($body)));
		}

		return (int) $m[1];
	}

	// -----------------------------------------------------------------
	// sessions
	// -----------------------------------------------------------------

	/**
	 * Sign in through the front end. AdminLogin::loginAsAdmin() cannot be used
	 * for this: it drives the admin area and asserts on the control panel
	 * heading, which a member never sees.
	 *
	 * @param string $name
	 * @param string|null $pass
	 */
	public function loginToForum($name, $pass = null)
	{
		$browser = $this->browser();

		$browser->amOnPage('/login.php');
		$browser->fillField('username', $name);
		$browser->fillField('userpass', $pass === null ? self::MEMBER_PASS : $pass);
		$browser->click('userlogin');

		if (isset($browser->webDriver))
		{
			// A real browser returns from click() before the form's navigation
			// has finished, so whatever the test asks for next races it and
			// often loses: the next amOnPage() starts loading, the login
			// response then arrives and wins, and the test finds itself back on
			// /login.php looking for a forum. Waiting for the redirect to leave
			// that page settles it, and times out with a useful message if the
			// sign-in was refused.
			$browser->waitForJS('return window.location.pathname.indexOf("/login.php") === -1;', 10);
		}
	}

	/**
	 * Drop the session.
	 *
	 * Emptying the jar rather than naming a cookie, because e107 takes its
	 * session cookie name from the cookie_name preference, so PHPSESSID is not
	 * reliably it and resetCookie() would silently leave the session standing.
	 */
	public function logoutFromForum()
	{
		$browser = $this->browser();

		if (isset($browser->webDriver))
		{
			// The browser has to be on the app's domain before its cookies can
			// be cleared, which is the same order WebDriverSession uses.
			$browser->amOnPage('/');
			$browser->webDriver->manage()->deleteAllCookies();

			return;
		}

		$browser->client->getCookieJar()->clear();
	}

	/**
	 * The token the page publishes, which is what a real client would send.
	 *
	 * Grab it after signing in, never before: e107 regenerates the session id on
	 * login, which retires a token minted for the guest session.
	 *
	 * @param string $page
	 * @return string
	 */
	public function grabForumToken($page)
	{
		$browser = $this->browser();
		$browser->amOnPage($page);

		$source = $browser->grabPageSource();

		if (!preg_match('/name=[\'"]e-token[\'"][^>]*(?:value|content)=[\'"]([^\'"]+)[\'"]/', $source, $m))
		{
			throw new \RuntimeException('No e-token published on '.$page);
		}

		return $m[1];
	}

	/**
	 * Send a quick reply the way the topic page's script does, from the topic page of $onThread.
	 *
	 * @param int $onThread the topic page the request is made from
	 * @param array $fields the form's own fields, such as thread and text
	 */
	public function sendForumQuickReply($onThread, array $fields)
	{
		$page = '/e107_plugins/forum/forum_viewtopic.php?id='.$onThread;

		$fields['action'] = 'quickreply';
		$fields['insert'] = 0;
		$fields['e-token'] = $this->grabForumToken($page);

		$this->browser()->haveHttpHeader('X-Requested-With', 'XMLHttpRequest');
		$this->app()->sendPostRequest($page, $fields);
	}

	// -----------------------------------------------------------------

	/**
	 * @return string
	 */
	private function probeSource()
	{
		return <<<'PHP'
<?php
// Fixture for the forum Cests. Written per suite, removed in _after().
$_E107['allow_guest'] = true;
$_E107['no_maintenance'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

$act = isset($_GET['act']) ? $_GET['act'] : '';

switch($act)
{
	case 'install':
		e107::getPlugin()->install_plugin_xml('forum', 'install');
		e107::getPlug()->clearCache()->buildAddonPrefLists();

		if(!e107::isInstalled('forum'))
		{
			echo "not installed\n";
			break;
		}

		// Empty the forum before the run starts.
		//
		// Two kinds of row outlive a test: the ones this fixture inserts through
		// the probe, and the ones the application creates when a test posts. The
		// Db module tracks neither, and the tests clean up after themselves only
		// when they pass, so a run that failed part way through leaves rows that
		// the next run's assertions count. That turns one real failure into a
		// second, unrelated-looking one on the next run.
		$failed = '';
		foreach(array('forum_post', 'forum_thread', 'forum', 'forum_track') as $table)
		{
			$failed .= e107_test_delete($table);
		}
		echo $failed === '' ? "PROBE_OK installed\n" : $failed;
		break;

	case 'uninstall':
		e107::getPlugin()->install_plugin_xml('forum', 'uninstall', array('delete_tables' => true));
		e107::getPlug()->clearCache()->buildAddonPrefLists();
		echo "PROBE_OK uninstalled\n";
		break;

	case 'mode':
		$config = e107::getConfig('core');
		if($_GET['m'] === 'default') { $config->remove('csrf_enforce'); }
		else { $config->set('csrf_enforce', (int) $_GET['m']); }
		$config->save(false, true, false);
		echo "PROBE_OK mode\n";
		break;

	case 'reports':
		$failed = e107_test_delete('generic', "gen_type = 'reported_post'");
		echo $failed === '' ? "PROBE_OK reports\n" : $failed;
		break;

	case 'attachdir':
		require_once(e_PLUGIN.'forum/forum_class.php');
		$forum = new e107forum();
		$dir = $forum->getAttachmentPath((int) $_GET['uid'], true);
		echo is_dir($dir) ? "PROBE_OK ATTACH_DIR=".$dir."\n" : "could not create ".$dir."\n";
		break;

	case 'attachfile':
		require_once(e_PLUGIN.'forum/forum_class.php');
		$forum = new e107forum();
		$dir = $forum->getAttachmentPath((int) $_GET['uid']);
		$name = basename((string) $_GET['file']);
		echo "PROBE_OK ATTACH_FILE=".(is_file($dir.$name) ? '1' : '0')."\n";
		break;

	case 'attachpost':
		$payload = json_decode($_GET['payload'], true);
		e107::getDb()->insert('forum_post', array(
			'post_entry'       => $_GET['entry'],
			'post_thread'      => (int) $_GET['thread'],
			'post_forum'       => (int) $_GET['forum'],
			'post_status'      => 0,
			'post_datestamp'   => time(),
			'post_user'        => (int) $_GET['user'],
			'post_ip'          => '127.0.0.1',
			'post_attachments' => e107::serialize($payload),
		));
		echo "PROBE_OK POST_ID=".e107::getDb()->lastInsertId()."\n";
		break;

	case 'counts':
		require_once(e_PLUGIN.'forum/forum_class.php');
		$forum = new e107forum();
		$forum->threadUpdateCounts((int) $_GET['thread']);
		echo "PROBE_OK counts\n";
		break;

	case 'newlist':
		require_once(e_PLUGIN.'forum/forum_class.php');
		$forum = new e107forum();
		$ids = array();
		foreach($forum->threadGetNew(50) as $row)
		{
			$ids[] = (int) $row['thread_id'];
		}
		echo "PROBE_OK NEW_THREADS=".implode(',', $ids)."\n";
		break;

	case 'viewed':
		$uid = (int) $_GET['uid'];
		$db = e107::getDb();
		if(!$db->count('user_extended', '(*)', 'WHERE user_extended_id='.$uid))
		{
			$db->insert('user_extended', array('user_extended_id' => $uid));
		}
		$db->update('user_extended', "user_plugin_forum_viewed = '"
			.$db->escape($_GET['list'])."' WHERE user_extended_id=".$uid);
		echo "PROBE_OK viewed\n";
		break;

	case 'purge':
		e107::getCache()->clear('forum_perms', false, true);
		foreach(glob(e_CACHE_CONTENT.'C_forum_perms_*.cache.php') ?: array() as $file)
		{
			@unlink($file);
		}
		// The class tree is cached too, and a class seeded straight into the
		// table would otherwise be invisible along with the hierarchy it names.
		e107::getUserClass()->clearCache();
		echo "PROBE_OK purge\n";
		break;

	case 'mailreset':
		$failed = '';
		foreach(array('mail_recipients', 'mail_content') as $table)
		{
			$failed .= e107_test_delete($table);
		}
		echo $failed === '' ? "PROBE_OK mailreset\n" : $failed;
		break;

	case 'theme':
		echo "PROBE_OK THEME_DIR=".str_replace(e_ROOT, '', THEME)."\n";
		break;

	case 'plugpref':
		$config = e107::getPlugConfig($_GET['plugin']);
		$config->reset()->setPref(json_decode($_GET['payload'], true));
		$config->save(false, true, false);
		echo "PROBE_OK plugpref\n";
		break;

	case 'pref':
		$config = empty($_GET['plugin']) ? e107::getConfig() : e107::getPlugConfig($_GET['plugin']);
		$was = $config->getPref($_GET['name']);
		echo is_array($was) ? "PROBE_PREF_WAS_JSON ".json_encode($was)."\n" : "PROBE_PREF_WAS ".(string) $was."\n";
		if(isset($_GET['json'])) { $config->setPref($_GET['name'], json_decode($_GET['json'], true)); }
		elseif($_GET['value'] === '') { $config->removePref($_GET['name']); }
		else { $config->setPref($_GET['name'], $_GET['value']); }
		$config->save(false, true, false);
		if(strpos($_GET['name'], 'url_config/') === 0) { eRouter::clearCache(); }
		echo "PROBE_OK pref\n";
		break;

	default:
		echo "unknown action\n";
}
PHP
			."\n".Probe::DELETE_FUNCTION;
	}
}
