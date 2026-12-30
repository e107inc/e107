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

use e107\Http\Request;
use e107\Http\Response;
use e107\Passkey\Passkey;
use e107\Passkey\Passkeys;
use e107\Passkey\Refusal;
use Test\SoftwareAuthenticator;

/**
 * The passkey sign-in page: the order of its checks, and what it hands the sign-in.
 */
class PasskeySignInTest extends \Test\Unit
{
	use \Test\MemberRows;
	use \Test\PasskeyFixtures;

	const PAGE = '/e107/index.php?passkey';

	const LOGIN = "/e107/login.php?from='here'";

	const TOKEN = 'the-form-token';

	/** @var array[] each service call, as its method then its arguments */
	private $calls;

	/** @var array<string, Refusal> what a service method throws instead of answering */
	private $refusals;

	/** @var array[] each token check and sign-in, in order, as its kind then its arguments */
	private $asked;

	/** @var bool what the sign-in answers */
	private $signsIn;

	/** @var array[] each message shown, as its type then its HTML */
	private $shown;

	/** @var int */
	private $parses;

	/** @var int */
	private $scriptsLoaded;

	protected function _before()
	{
		$this->havePasskeyTable();
		\e107::coreLan('passkey');

		$this->calls = array();
		$this->refusals = array();
		$this->asked = array();
		$this->signsIn = false;
		$this->shown = array();
		$this->parses = 0;
		$this->scriptsLoaded = 0;
	}

	protected function _after()
	{
		$this->dropPasskeyTable();
		$this->dropMemberRows();
	}

	public function testASignedInVisitorGoesOnToTheLoginPageAndNothingIsAsked()
	{
		foreach($this->everyRequest() as $form)
		{
			$this->assertRedirect(self::LOGIN, $this->respond(array('isSignedIn' => true), $form));
		}

		self::assertSame(array(), $this->calls);
		self::assertSame(array(), $this->asked);
		self::assertSame(array(), $this->shown);
	}

	public function testWhilePasskeysCannotBeUsedHereEveryRequestLeadsToTheLoginPage()
	{
		foreach($this->everyRequest() as $form)
		{
			$this->assertRedirect(self::LOGIN, $this->respond(array('service' => $this->service(false)), $form));
		}

		self::assertSame(array_fill(0, 3, array('isAvailable')), $this->calls);
		self::assertSame(array(), $this->asked);
		self::assertSame(array(), $this->shown);
	}

	public function testTheSignInViewAsksTheBrowserForAnyPasskeyOfTheSite()
	{
		$page = $this->respond()->getPage();

		self::assertSame(0, $this->parses, 'nothing is drawn before the theme header');
		self::assertSame(0, $this->scriptsLoaded);
		self::assertSame(LAN_PASSKEY_SIGN_IN, $page->getCaption());

		$html = $page->render();
		$options = $this->optionsIn($html);

		self::assertSame(1, $this->scriptsLoaded);
		self::assertStringStartsWith("<form id='passkey-signin' method='post' action='".self::PAGE."' data-passkey-ceremony='get' data-passkey-options='", $html);
		self::assertStringContainsString("><input type='hidden' name='e-token' value='form-token-value' /><input type='hidden' name='passkey_action' value='signin' /><input type='hidden' name='passkey_ticket' value='", $html);
		self::assertSame('example.org', $options['rpId']);
		self::assertSame(array(), $options['allowCredentials']);
		self::assertSame('required', $options['userVerification']);
		self::assertNotSame('', $this->ticketIn($html));
		self::assertSame('', $this->between($html, "name='passkey_answer' value='", "'"));
		self::assertStringContainsString("href='/e107/login.php?from=&#039;here&#039;'>".LAN_PASSKEY_SIGNIN_WITH_PASSWORD.'</a>', $html);
		self::assertStringContainsString('data-passkey-start', $html);
		self::assertStringNotContainsString('data-passkey-wait', $html, 'the browser is asked as the page loads');
		self::assertStringNotContainsString('userlogin', $html);
		self::assertSame(array(array('isAvailable'), array('beginSignIn')), $this->calls);
	}

	public function testTheSignInViewIsFramedAsTheLoginPageIsAndDrawsTheQueuedMessages()
	{
		$asked = 0;
		$template = \e107::getCoreTemplate('passkey', 'signin', false);

		$page = $this->respond(array('renderMessages' => function () use (&$asked)
		{
			$asked++;

			return "<div class='s-message'>queued</div>";
		}))->getPage();

		self::assertSame(0, $asked, 'nothing is drawn before the theme header');
		self::assertSame(array('header' => $template['header'], 'footer' => $template['footer']), $page->getFrame());
		self::assertStringContainsString("<div id='login-template'>", $template['header']);
		self::assertStringContainsString('{LOGO: login}', $template['header']);
		self::assertSame('login_page', $page->getMode());

		$html = $page->render();

		self::assertSame(1, $asked);
		self::assertSame(1, substr_count($html, "<div class='s-message'>queued</div>"));
		self::assertLessThan(strpos($html, LAN_PASSKEY_SIGNIN_INTRO), strpos($html, 'queued'), 'the messages come first');
	}

	public function testAPostWithoutAValidTokenSignsNobodyInAndSpendsNoTicket()
	{
		$authenticator = $this->aMemberWithAPasskey();
		$ceremony = $this->examplePasskeys(true)->beginSignIn();
		$answer = self::answerToSignIn($ceremony, $authenticator);

		foreach(array(self::TOKEN.'x', '', null) as $token)
		{
			$html = $this->respond(array(), array('passkey_ticket' => $ceremony->getTicket(), 'passkey_answer' => $answer), $token)->getPage()->render();

			self::assertNotSame($ceremony->getTicket(), $this->ticketIn($html));
			self::assertMatchesRegularExpression("#^<form id='passkey-signin' [^>]* data-passkey-wait=''>#", $html);
		}

		self::assertSame(array(array('token', self::TOKEN.'x'), array('token', ''), array('token', '')), $this->asked);
		self::assertSame(array_fill(0, 3, array('error', LAN_PASSKEY_FORM_EXPIRED)), $this->shown);
		self::assertInstanceOf(Passkey::class, $this->examplePasskeys(true)->verifySignIn($ceremony->getTicket(), $answer), 'the ticket is still unspent');
	}

	public function testTheTokenIsCheckedBeforeTheAnswerIsHandedToTheSignIn()
	{
		$this->respond(array(), array('passkey_ticket' => 'the ticket', 'passkey_answer' => '{"the":"answer"}'));

		self::assertSame(array(array('token', self::TOKEN), array('signIn', '{"the":"answer"}', 'the ticket')), $this->asked);
		self::assertSame(array(array('isAvailable'), array('beginSignIn')), $this->calls, 'the sign-in, not the page, verifies the answer');
	}

	public function testOnlyStringsArePostedOn()
	{
		$this->respond(array(), array('passkey_ticket' => array('t'), 'passkey_answer' => array('a')), array(self::TOKEN));
		$this->respond(array(), array('passkey_ticket' => array('t'), 'passkey_answer' => array('a')));

		self::assertSame(array(array('token', ''), array('token', self::TOKEN), array('signIn', '', '')), $this->asked);
	}

	public function testASignInThatSucceededGoesBackToThePage()
	{
		$this->signsIn = true;

		$this->assertRedirect(self::PAGE, $this->respond(array(), array('passkey_ticket' => 't', 'passkey_answer' => 'a')));
		self::assertSame(array(array('isAvailable')), $this->calls);
	}

	public function testARefusedSignInDrawsThePageAgainWithANewTicket()
	{
		$html = $this->respond(array(), array('passkey_ticket' => 'the ticket', 'passkey_answer' => 'a'))->getPage()->render();

		self::assertStringContainsString("data-passkey-ceremony='get'", $html);
		self::assertMatchesRegularExpression("#^<form id='passkey-signin' [^>]* data-passkey-wait=''>#", $html, 'trying again is the visitor\'s to start');
		self::assertNotSame('', $this->ticketIn($html));
		self::assertNotSame('the ticket', $this->ticketIn($html));
		self::assertSame(array(), $this->shown, 'the sign-in queues its own message');
		self::assertSame(array(array('isAvailable'), array('beginSignIn')), $this->calls);
	}

	public function testWhenNoSignInCanBeginThePageLeadsToTheLoginPage()
	{
		$this->refusals['beginSignIn'] = new Refusal('storage');

		foreach(array(null, array('passkey_ticket' => 't', 'passkey_answer' => 'a')) as $form)
		{
			$this->assertRedirect(self::LOGIN, $this->respond(array(), $form));
		}
	}

	public function testWronglyTypedArgumentsAreRefused()
	{
		foreach(array(array('isSignedIn' => 0), array('isSignedIn' => null), array('loginUrl' => null), array('loginUrl' => array())) as $with)
		{
			try
			{
				$this->signIn($with);
				self::fail('Accepted '.var_export($with, true));
			}
			catch(\InvalidArgumentException $expected)
			{
				self::assertSame(array(), $this->calls);
			}
		}

		$ceremony = $this->examplePasskeys(true)->beginSignIn();

		foreach(array(null, 1, 'yes') as $atOnce)
		{
			try
			{
				$this->pages()->signingIn($ceremony, self::LOGIN, $atOnce, function () { return ''; });
				self::fail('Accepted '.var_export($atOnce, true).' for whether to ask at once');
			}
			catch(\InvalidArgumentException $expected)
			{
				self::assertSame(0, $this->parses);
			}
		}

		foreach(array('no such function', false, array()) as $renderMessages)
		{
			try
			{
				$this->pages()->signingIn($ceremony, self::LOGIN, true, $renderMessages);
				self::fail('Accepted '.var_export($renderMessages, true).' for what draws the messages');
			}
			catch(\InvalidArgumentException $expected)
			{
				self::assertSame(0, $this->parses);
			}
		}

		foreach(array(array(null, PasskeySignIn::RELATIVE_URL), array(array(), PasskeySignIn::RELATIVE_URL), array('https://example.org/', null)) as $arguments)
		{
			try
			{
				PasskeyPages::addressAtSiteUrl($arguments[0], $arguments[1]);
				self::fail('Accepted '.var_export($arguments, true));
			}
			catch(\InvalidArgumentException $expected)
			{
			}
		}
	}

	/**
	 * @param string $url
	 * @param Response $response
	 * @return void
	 */
	private function assertRedirect($url, Response $response)
	{
		self::assertTrue($response->isRedirect());
		self::assertSame(303, $response->getStatusCode());
		self::assertSame($url, $response->getHeaderLine('Location'));
	}

	/**
	 * @return array[]|null[] a GET, a POST with the token and a POST without it, as {@see PasskeySignInTest::respond()} takes them
	 */
	private function everyRequest()
	{
		return array(null, array('passkey_ticket' => 't', 'passkey_answer' => 'a'), array('e-token' => 'x'));
	}

	/**
	 * @param array $with {@see PasskeySignInTest::signIn()}
	 * @param array|null $form the fields posted; a GET when null
	 * @param mixed $token the e-token posted with them; none when null
	 * @return Response
	 */
	private function respond(array $with = array(), $form = null, $token = self::TOKEN)
	{
		if(null === $form)
		{
			return $this->signIn($with)->handle(new Request('GET', 'passkey'));
		}

		return $this->signIn($with + array('post' => (null === $token ? array() : array('e-token' => $token)) + $form))->handle(new Request('POST', 'passkey'));
	}

	/**
	 * @return SoftwareAuthenticator the authenticator of a passkey stored for a new member
	 */
	private function aMemberWithAPasskey()
	{
		$authenticator = new SoftwareAuthenticator(-7);
		$this->enrol($this->examplePasskeys(true), $this->haveMemberNamed('Passkey Sign In', 'pk_signin_page'), $authenticator, 'Phone');

		return $authenticator;
	}

	/**
	 * @param string $html
	 * @return array
	 */
	private function optionsIn($html)
	{
		return json_decode(html_entity_decode($this->between($html, "data-passkey-options='", "'"), ENT_QUOTES, 'UTF-8'), true);
	}

	/**
	 * @param string $html
	 * @return string
	 */
	private function ticketIn($html)
	{
		return html_entity_decode($this->between($html, "name='passkey_ticket' value='", "'"), ENT_QUOTES, 'UTF-8');
	}

	/**
	 * @param string $html
	 * @param string $before
	 * @param string $after
	 * @return string
	 */
	private function between($html, $before, $after)
	{
		$start = strpos($html, $before);
		self::assertNotFalse($start, $before.' is not in '.$html);
		$start += strlen($before);

		return (string) substr($html, $start, strpos($html, $after, $start) - $start);
	}

	/**
	 * @param bool $available
	 * @return Passkeys the real service, with each call recorded
	 */
	private function service($available)
	{
		return new \Test\RecordingPasskeys($this->examplePasskeys($available), $this->calls, $this->refusals);
	}

	/**
	 * @return PasskeyPages drawing from the core passkey template, counting each parse and each time the script is loaded
	 */
	private function pages()
	{
		$tp = \e107::getParser();

		return new PasskeyPages(
			\e107::getCoreTemplate('passkey', null, false),
			self::PAGE,
			'https://example.org/',
			'form-token-value',
			function ($markup, array $vars) use ($tp)
			{
				$this->parses++;

				return $tp->parseTemplate($markup, true, null, new \e_vars($vars));
			},
			function ($time)
			{
				return 'at '.$time;
			},
			function ()
			{
				$this->scriptsLoaded++;
			}
		);
	}

	/**
	 * @param array $with what differs from a guest who posted nothing
	 * @return PasskeySignIn
	 */
	private function signIn(array $with = array())
	{
		$with += array(
			'service'        => $this->service(true),
			'isSignedIn'     => false,
			'post'           => array(),
			'loginUrl'       => self::LOGIN,
			'renderMessages' => function () { return ''; },
		);

		return new PasskeySignIn(
			$with['service'],
			$with['isSignedIn'],
			$with['post'],
			$this->pages(),
			$with['loginUrl'],
			function ($token)
			{
				$this->asked[] = array('token', $token);

				return PasskeySignInTest::TOKEN === $token;
			},
			function ($answer, $ticket)
			{
				$this->asked[] = array('signIn', $answer, $ticket);

				return $this->signsIn;
			},
			function ($type, $html)
			{
				$this->shown[] = array($type, $html);
			},
			$with['renderMessages']
		);
	}
}
