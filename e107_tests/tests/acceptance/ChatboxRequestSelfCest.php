<?php

/**
 * Where the chatbox sends a visitor who arrived on a rewritten URL (#5614).
 *
 * The plugin built its form actions and its paginator out of e_SELF, which
 * names the script the request resolved to rather than the address the visitor
 * asked for. On a site with SEF URLs those two differ, so submitting the
 * chatbox or following a page link took the visitor off the URL they were
 * reading and onto the underlying entry script.
 *
 * mod_rewrite is not configured in this docroot, so a rewrite's two halves
 * are made here: a path after the script's name moves the request address
 * off the executed script, and a probe that boots with a rewrite's query
 * ahead of the visitor's moves the query off the visitor's address.
 *
 * The addresses here are deliberately slashless, because that is the ordinary
 * SEF shape and it is the one that tells the two constants apart: e_REQUEST_URL
 * is the request verbatim, while e_REQUEST_SELF appends a trailing slash to any
 * path not ending in .php. The paginator wants the second, because it supplies
 * its own query; the three form actions want the first.
 *
 * The menu is exercised through a probe in the docroot: a menu renders inside a
 * page, and placing one in the installed theme's layout would be a test of the
 * layout. The probe supplies the $sql and $ns the menu file expects from the
 * scope that renders it, and nothing else. The form itself is behind USER, so
 * these tests sign in; anonymous posting is off on a stock install.
 */
class ChatboxRequestSelfCest
{
	const PLUGIN = 'chatbox_menu';

	const PROBE_FILE = 'e107_tests_chatbox_request_self_probe.php';

	const CHAT_PROBE_FILE = 'e107_tests_chatbox_rewritten_chat_probe.php';

	const CHAT_PAGE = '/e107_plugins/chatbox_menu/chat.php';

	/** The address the visitor asked for, as a path after the script's name. */
	const REWRITTEN = '/chat/talk-to-us';

	/** The same address with the visitor's own query on it, two parameters deep so the separator is under test too. */
	const REWRITTEN_QUERY = '/chat/talk-to-us?from=older&order=asc';

	/** How that address has to arrive in an attribute: a raw ampersand there is a character reference the browser may decode. */
	const ENCODED_QUERY = '/chat/talk-to-us?from=older&amp;order=asc';

	/** What a rewrite hands the script, which is the script's business and never an address to send the visitor back to. */
	const REWRITE_TARGET_QUERY = 'cb=talk-to-us';

	/** One more than chat.php's page size, so the paginator has a second page. */
	const SEEDED_POSTS = 31;

	/** The query a link to the second page carries. */
	const SECOND_PAGE_QUERY = 'cbfrom=30';

	const MENU_PROBE = <<<'PHP'
require_once(HEADERF);

$sql = e107::getDb();
$ns = e107::getRender();

require(e_PLUGIN.'chatbox_menu/chatbox_menu.php');

require_once(FOOTERF);
PHP;

	/** What chat.php renders where the page links go when there is only one page. */
	const EMPTY_PAGINATOR = "<div class='nextprev'></div>";

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled(self::PLUGIN);
		$I->haveProbe(self::CHAT_PROBE_FILE, $this->probeSource("require(e_PLUGIN.'chatbox_menu/chat.php');"));
		$I->haveProbe(self::PROBE_FILE, $this->probeSource(self::MENU_PROBE));
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropPluginInstall(self::PLUGIN);
		$I->dropPluginProbe();
	}

	public function theMenuFormPostsBackToTheRequestedUrl(AcceptanceTester $I)
	{
		$I->wantTo('post a chatbox message without leaving the page I am reading');

		$I->loginAsAdmin();
		$I->amOnPage('/' . self::PROBE_FILE . self::REWRITTEN);

		$I->assertSame(200, $I->grabResponseCode());
		$I->assertStringEndsWith(
			self::REWRITTEN,
			$this->grabFormAction($I, "#<form id='chatbox' method='post' action='([^']*)'#"),
			'the chatbox menu has to post back to the address the visitor asked for, character for character'
		);
	}

	public function theMenuFormKeepsTheVisitorsOwnQuery(AcceptanceTester $I)
	{
		$I->wantTo('post a chatbox message from page two and still be on page two');

		$I->loginAsAdmin();
		$I->amOnPage('/' . self::PROBE_FILE . self::REWRITTEN_QUERY);

		$action = $this->grabFormAction($I, "#<form id='chatbox' method='post' action='([^']*)'#");

		$I->assertStringEndsWith(self::ENCODED_QUERY, $action,
			"the query belongs to the visitor's address, and it has to survive the attribute intact");
		$I->assertStringNotContainsString(self::REWRITE_TARGET_QUERY, $action,
			'the parameters the rewrite synthesised are an address the visitor never asked for');
	}

	public function theModerationFormKeepsTheVisitorsOwnQuery(AcceptanceTester $I)
	{
		$I->wantTo('block a chatbox post and stay on the page I moderated from');

		$I->loginAsAdmin();
		$I->amOnPage('/' . self::CHAT_PROBE_FILE . self::REWRITTEN_QUERY);

		$action = $this->grabFormAction($I, "#<form method='post' action='([^']*)'>#");

		$I->assertStringEndsWith(self::ENCODED_QUERY, $action,
			'a moderator on page two has to be returned to page two');
		$I->assertStringNotContainsString(self::REWRITE_TARGET_QUERY, $action,
			'the parameters the rewrite synthesised are an address the visitor never asked for');
	}

	public function theModerationFormKeepsItsQueryWithNoRewriteAtAll(AcceptanceTester $I)
	{
		$I->wantTo('moderate from page two of a site that rewrites nothing and stay on page two');

		$I->loginAsAdmin();
		$I->amOnPage(self::CHAT_PAGE . strstr(self::REWRITTEN_QUERY, '?'));

		$I->assertStringEndsWith(
			self::CHAT_PAGE . strstr(self::ENCODED_QUERY, '?'),
			$this->grabFormAction($I, "#<form method='post' action='([^']*)'>#"),
			'most sites rewrite nothing, and the request constants have to hold their query there too'
		);
	}

	public function thePaginatorLinksBackToTheRequestedUrl(AcceptanceTester $I)
	{
		$I->wantTo('follow a chatbox page link without being dropped on the entry script');

		$this->seedPosts($I);

		$I->amOnPage(self::CHAT_PAGE . self::REWRITTEN);

		$source = $I->grabPageSource();

		$I->assertStringContainsString(self::REWRITTEN . '/?' . self::SECOND_PAGE_QUERY, $source,
			'the page links have to keep the visitor on the address they asked for, with the trailing slash e_REQUEST_SELF adds so the query composes');
		$I->assertStringNotContainsString('chat.php?' . self::SECOND_PAGE_QUERY, $source,
			'no page link may drop the visitor on the entry script');
	}

	public function thePaginatorAdvancesToTheNextPageOfPosts(AcceptanceTester $I)
	{
		$I->wantTo('reach the oldest chatbox posts by following a page link');

		$this->seedPosts($I);

		$I->amOnPage('/' . self::CHAT_PROBE_FILE . self::REWRITTEN . '/?' . self::SECOND_PAGE_QUERY);

		$source = $I->grabPageSource();

		$I->assertStringContainsString($this->seededMessage(self::SEEDED_POSTS - 1), $source,
			'the offset a page link carries has to reach the query, on a rewritten address as much as a plain one');
		$I->assertStringNotContainsString($this->seededMessage(0), $source,
			'page two of the chatbox is page two, not page one under another address');
	}

	public function thePaginatorCountsOnlyThePostsAVisitorCanSee(AcceptanceTester $I)
	{
		$I->wantTo('be offered a second page of chatbox posts only when there is a second page');

		$this->seedPosts($I, 1);

		$I->amOnPage(self::CHAT_PAGE);

		$source = $I->grabPageSource();

		$I->assertStringContainsString($this->seededMessage(0), $source,
			'precondition: the posts a visitor may see have to render');
		$I->assertStringContainsString(self::EMPTY_PAGINATOR, $source,
			'the posts this visitor may see fill one page, and a post held back from them is not a post to offer them a page of');
	}

	public function aPathAfterTheScriptCannotKeyThePaginator(AcceptanceTester $I)
	{
		$I->wantTo('see the chat page offer the pages it has, whatever path follows its name');

		$this->seeOnePage($I, '/' . \Test\PagerAddress::KEYED_PARAMETERS);
	}

	public function anXRewriteUrlHeaderSentToApacheMovesNoPageLink(AcceptanceTester $I)
	{
		$I->wantTo('see the chat page link its pages from the address the server was sent, whatever X-Rewrite-Url says');

		$this->seedPosts($I);

		$I->haveHttpHeader('X-Rewrite-Url', self::REWRITTEN);
		$I->amOnPage(self::CHAT_PAGE);

		$source = $I->grabPageSource();

		$I->assertStringContainsString('chat.php?' . self::SECOND_PAGE_QUERY, $source,
			'the page links have to follow the address Apache was sent');
		$I->assertStringNotContainsString(self::REWRITTEN, $source,
			'only an IIS rewrite reports an address through X-Rewrite-Url, and anywhere else it is a header the visitor wrote');
	}

	public function aCommaInTheAddressCannotRelabelThePages(AcceptanceTester $I)
	{
		$I->wantTo('follow a numbered page link from a chat page whose address has commas in it');

		$this->seedPosts($I);

		$I->amOnPage(self::CHAT_PAGE . \Test\PagerAddress::COMMA_PATH);

		$source = $I->grabPageSource();

		$I->assertStringContainsString('/?' . self::SECOND_PAGE_QUERY . "'", $source,
			'the page links have to keep their own query after an address with commas in it');
		\Test\PagerAddress::seePagesLabelledByNumber($I, $source);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $path what follows the script's name
	 * @return void
	 */
	private function seeOnePage(AcceptanceTester $I, $path)
	{
		$I->amOnPage(self::CHAT_PAGE . $path);

		$I->assertStringContainsString(self::EMPTY_PAGINATOR, $I->grabPageSource(),
			'an empty chatbox has one page, and nothing in the requested address is the paginator\'s');
	}

	private function grabFormAction(AcceptanceTester $I, $pattern)
	{
		$source = $I->grabPageSource();

		$I->assertMatchesRegularExpression($pattern, $source,
			'precondition: the form under test has to be on the page at all');
		preg_match($pattern, $source, $match);

		return $match[1];
	}

	/** Inserted oldest first, so row order contradicts cb_datestamp DESC and an unordered query cannot pass as an ordered one. */
	private function seedPosts(AcceptanceTester $I, $blockedFromTheOldest = 0)
	{
		for ($i = self::SEEDED_POSTS - 1; $i >= 0; $i--)
		{
			$I->haveInDatabase('e107_chatbox', array(
				'cb_nick'      => '1.e107tests',
				'cb_message'   => $this->seededMessage($i),
				'cb_datestamp' => time() - $i,
				'cb_blocked'   => ($i >= self::SEEDED_POSTS - $blockedFromTheOldest) ? 1 : 0,
				'cb_ip'        => '127.0.0.1',
			));
		}
	}

	private function seededMessage($index)
	{
		return 'Seeded by ChatboxRequestSelfCest, post ' . $index;
	}

	/**
	 * @param string $run PHP to run once e107 has booted
	 * @return string a docroot script that boots holding the query a rewrite onto it with [QSA] would hand it, ahead of the visitor's own
	 */
	private function probeSource($run)
	{
		return sprintf(<<<'PHP'
<?php
// Fixture for ChatboxRequestSelfCest.
$_SERVER['QUERY_STRING'] = rtrim('%s&'.$_SERVER['QUERY_STRING'], '&');
parse_str($_SERVER['QUERY_STRING'], $_GET);
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
%s

PHP
			, self::REWRITE_TARGET_QUERY, $run);
	}
}
