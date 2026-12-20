<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\User;

use e107\Passkey\SignatureSelfTest;

/**
 * {PASSKEY_SIGNIN}: when the login forms offer a passkey, and where the link leads.
 */
class PasskeySignInShortcodeTest extends \Test\Unit
{
	use \Test\MemberRows;
	use \Test\PasskeyFixtures;

	/** @var callable[] run in _after(), last first */
	private $restore = array();

	protected function _before()
	{
		$this->havePasskeyTable();
		\e107::coreLan('passkey');
		$this->restore = array();

		$this->restore[] = self::withSuperglobal($_SERVER, 'HTTP_HOST', 'example.org');
		$this->restore[] = $this->withCorePrefs(array('passkeys' => '1', 'siteurl' => 'https://example.org/'));
		$this->restore[] = $this->withCurrentUser(new \e_user());
	}

	protected function _after()
	{
		foreach(array_reverse($this->restore) as $restore)
		{
			$restore();
		}

		$this->dropPasskeyTable();
		$this->dropMemberRows();
	}

	public function testWithTheSwitchOffThereIsNoLinkAndNothingIsAsked()
	{
		foreach(array('0', null, '') as $switch)
		{
			$restore = $this->withCorePrefs(array('passkeys' => $switch));
			$this->parse('{PASSKEY_SIGNIN}');
			\e107::getDb('passkey')->resetTableList();
			$selfTested = self::selfTestAnswer(null);
			$queries = array(\e107::getDb()->queryCount(), \e107::getDb('passkey')->queryCount());

			try
			{
				self::assertSame('', $this->parse('{PASSKEY_SIGNIN}'), var_export($switch, true));
				self::assertSame('', $this->parse('{PASSKEY_SIGNIN: class=btn}'), var_export($switch, true));
				self::assertSame($queries, array(\e107::getDb()->queryCount(), \e107::getDb('passkey')->queryCount()), 'no query');
				self::assertNull(self::selfTestAnswer(null), 'no signature self-test');
			}
			finally
			{
				self::selfTestAnswer($selfTested);
				$restore();
			}
		}
	}

	public function testEachLoginFormIsAsItWasWithTheSwitchOff()
	{
		$restore = $this->withCorePrefs(array('passkeys' => '0'));

		try
		{
			foreach(self::loginForms() as $form => $was)
			{
				self::assertSame($was, str_replace(self::tokenIn($form), '', $form), 'the token is all that was added');
				self::assertSame($this->parse($was), $this->parse($form));
			}
		}
		finally
		{
			$restore();
		}
	}

	public function testWithTheSwitchOnEachLoginFormOffersThePasskeyOnce()
	{
		foreach(self::loginForms() as $form => $was)
		{
			$link = $this->parse(self::tokenIn($form));
			$html = $this->parse($form);

			self::assertStringStartsWith("<a class='passkey-signin ", $link);
			self::assertSame(1, substr_count($html, "class='passkey-signin"));
			self::assertSame($this->parse($was), str_replace($link, '', $html));
		}
	}

	public function testTheLinkLeadsToTheSignInPageAtThisAddress()
	{
		self::assertSame("<a class='passkey-signin' href='".e_HTTP."index.php?passkey'>".LAN_PASSKEY_SIGN_IN.'</a>', $this->parse('{PASSKEY_SIGNIN}'));
		self::assertSame("<a class='passkey-signin btn btn-link' href='".e_HTTP."index.php?passkey'>".LAN_PASSKEY_SIGN_IN.'</a>', $this->parse('{PASSKEY_SIGNIN: class=btn btn-link}'));
	}

	public function testOnlyAClassNamedAsSuchIsAddedAndItIsEscaped()
	{
		self::assertSame("<a class='passkey-signin' href='".e_HTTP."index.php?passkey'>".LAN_PASSKEY_SIGN_IN.'</a>', $this->parse('{PASSKEY_SIGNIN=btn}'));
		self::assertSame("<a class='passkey-signin' href='".e_HTTP."index.php?passkey'>".LAN_PASSKEY_SIGN_IN.'</a>', passkey_signin_shortcode(array('class' => array('btn'))));
		self::assertSame("<a class='passkey-signin a&#039; onclick=&#039;x' href='".e_HTTP."index.php?passkey'>".LAN_PASSKEY_SIGN_IN.'</a>', passkey_signin_shortcode(array('class' => "a' onclick='x")));
	}

	public function testAtATwinOfTheSiteUrlTheLinkLeadsToTheSignInPageAtTheSiteUrl()
	{
		$twins = array(
			array('https://example.org/', 'www.example.org', 'https://example.org/index.php?passkey'),
			array('https://www.example.org', 'example.org', 'https://www.example.org/index.php?passkey'),
			array("https://example.org/a'<b>/", 'www.example.org', 'https://example.org/a&#039;&lt;b&gt;/index.php?passkey'),
		);

		foreach($twins as $twin)
		{
			$restore = $this->withCorePrefs(array('siteurl' => $twin[0]));
			$host = self::withSuperglobal($_SERVER, 'HTTP_HOST', $twin[1]);

			try
			{
				self::assertSame("<a class='passkey-signin' href='".$twin[2]."'>".LAN_PASSKEY_SIGN_IN.'</a>', $this->parse('{PASSKEY_SIGNIN}'), $twin[1]);
			}
			finally
			{
				$host();
				$restore();
			}
		}
	}

	public function testAnyOtherObstacleAloneOrBesideAnotherAddressLeavesNoLink()
	{
		$this->dropPasskeyTable();

		foreach(array('example.org', 'www.example.org') as $host)
		{
			$restore = self::withSuperglobal($_SERVER, 'HTTP_HOST', $host);

			try
			{
				self::assertSame('', $this->parse('{PASSKEY_SIGNIN}'), $host);
			}
			finally
			{
				$restore();
			}
		}

		$this->havePasskeyTable();
		$restore = $this->withCorePrefs(array('siteurl' => 'http://example.org/'));

		try
		{
			self::assertSame('', $this->parse('{PASSKEY_SIGNIN}'), 'a Site URL that cannot have passkeys');
		}
		finally
		{
			$restore();
		}
	}

	public function testASignedInVisitorIsNotOfferedTheLink()
	{
		$member = new \e_user();
		$member->setData(array('user_id' => 1, 'user_name' => 'admin'));
		$restore = $this->withCurrentUser($member);

		try
		{
			self::assertSame('', $this->parse('{PASSKEY_SIGNIN}'));
		}
		finally
		{
			$restore();
		}
	}

	public function testWhileTheSiteIsClosedForMaintenanceThereIsNoLink()
	{
		$restore = $this->withCorePrefs(array('maintainance_flag' => 254));

		try
		{
			self::assertSame('', $this->parse('{PASSKEY_SIGNIN}'));
		}
		finally
		{
			$restore();
		}

		self::assertStringContainsString('passkey-signin', $this->parse('{PASSKEY_SIGNIN}'), 'open again');
	}

	/**
	 * The shortcode parser is built before the loop opens: its first construction in a process can read plugin preferences on the shared handle.
	 */
	public function testALegacyLoopOnTheSharedDatabaseHandleSeesEveryRow()
	{
		$ids = array($this->haveMemberNamed('Loop One', 'pk_link_loop_one'), $this->haveMemberNamed('Loop Two', 'pk_link_loop_two'), $this->haveMemberNamed('Loop Three', 'pk_link_loop_three'));
		$sql = \e107::getDb();
		$seen = array();
		$links = 0;
		\e107::getScParser();

		$sql->createQueryBuilder()->select('user_id')->from('user')->whereIn('user_id', $ids)->orderBy('user_id', 'ASC')->execute();

		while(is_array($row = $sql->fetch()))
		{
			$seen[] = (int) $row['user_id'];
			$sql->resetTableList();
			\e107::getDb('passkey')->resetTableList();
			$links += substr_count($this->parse('{PASSKEY_SIGNIN}'), 'passkey-signin');
		}

		self::assertSame($ids, $seen);
		self::assertSame(3, $links);
	}

	/**
	 * @param string $markup
	 * @return string
	 */
	private function parse($markup)
	{
		return \e107::getParser()->parseTemplate($markup, true);
	}

	/**
	 * @return string[] each login form that offers a passkey, as it is now, keyed to what it was before
	 */
	private static function loginForms()
	{
		$forms = array();

		foreach(array(
			'e107_core/templates/login_template.php'          => "        {LOGIN_TABLE_SUBMIT=large}\n",
			'e107_plugins/login_menu/login_menu_template.php' => "            {LM_LOGINBUTTON}\n",
			'e107_plugins/signin/templates/signin_template.php' => "\t\t\t\t\t<input class=\"btn btn-primary btn-block\" type=\"submit\" name=\"userlogin\" id=\"bs3-userlogin\" value=\"{LAN=LAN_SIGNIN_SIGNIN}\">\t\t\t\n",
		) as $file => $line)
		{
			$text = file_get_contents(e_BASE.$file);
			preg_match_all('/^.*\{PASSKEY_SIGNIN[^}]*\}.*\n/m', $text, $found);

			self::assertCount(1, $found[0], $file);
			$forms[$found[0][0]] = $line;
		}

		return $forms;
	}

	/**
	 * @param string $form
	 * @return string the {PASSKEY_SIGNIN} token in it
	 */
	private static function tokenIn($form)
	{
		preg_match('/\{PASSKEY_SIGNIN[^}]*\}/', $form, $token);

		return $token[0];
	}

	/**
	 * @param bool|null $answer what {@see SignatureSelfTest::passes()} is to remember, null for nothing yet
	 * @return bool|null what it remembered
	 */
	private static function selfTestAnswer($answer)
	{
		$swap = \Closure::bind(function ($answer)
		{
			$was = self::$passes;
			self::$passes = $answer;

			return $was;
		}, null, SignatureSelfTest::class);

		return $swap($answer);
	}
}
