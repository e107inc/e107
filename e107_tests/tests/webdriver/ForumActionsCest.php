<?php

/**
 * The forum's click handlers, in a browser that actually runs them.
 *
 * Four defects live entirely in forum.js and its neighbour in core, and none of
 * them is reachable from PhpBrowser, which runs no JavaScript at all:
 *
 *  - forum.js filtered its elements with jQuery's one(), a one-time event
 *    binder, where the jQuery-Once idiom once() was meant. Given a name and no
 *    handler, one() returns the set untouched, so nothing was marked and
 *    nothing filtered. Every successful track and quick reply calls
 *    attachBehaviors() again, so each one bound another click handler to every
 *    action on the page.
 *  - Core's a[data-confirm] handler returned the answer from confirm(), and
 *    jQuery turns a false return into preventDefault() plus stopPropagation().
 *    stopPropagation() only stops the event reaching ancestors; a second
 *    handler on the same element still runs. forum.js binds one, and binds it
 *    first, so a moderator who clicked Cancel on "delete this thread?" deleted
 *    the thread.
 *  - The quick-reply text was read by calling getContent() on whatever
 *    tinymce.get() returned, for every action including moderator links on
 *    pages with no quick-reply box at all. A page carrying TinyMCE for
 *    anything else threw before the request was made.
 *  - No error callback, so a refused or broken request produced no message and
 *    no trace, which looks exactly like a click that never fired.
 *
 * csrf_enforce is pinned to 0 for every case that asserts an absence. Those
 * are about what the browser does with a click; a request refused for a token
 * reason would satisfy "nothing happened" without the dialog having anything to
 * do with it. The token modes have their own coverage in CsrfOverTlsCest and
 * CsrfPlainHttpCest. The one case that asserts a presence lifts the pin, so the
 * token the synthesised POST appends is actually validated somewhere.
 */
class ForumActionsCest
{
	/** Counts calls rather than completions, so there is no race to lose. */
	const COUNT_AJAX = <<<'JS'
window.__forumAjax = 0;
var original = jQuery.ajax;
jQuery.ajax = function (options) {
	window.__forumAjax++;
	if (window.__forumAjaxHeld) { return jQuery.Deferred().promise(); }
	if (window.__forumAjaxAnswered) { options.complete(); return jQuery.Deferred().resolve().promise(); }
	return original.apply(this, arguments);
};
JS;

	/** Leaves every request COUNT_AJAX counts pending, never sent and never answered. */
	const HOLD_REQUESTS = 'window.__forumAjaxHeld = true;';

	/** Completes every request COUNT_AJAX counts inside the click that sent it, unsent and unanswered, like a site that answers faster than a double click. */
	const COMPLETE_REQUESTS_AT_ONCE = 'window.__forumAjaxAnswered = true;';

	const CAPTURE_ERRORS = <<<'JS'
window.__forumErrors = [];
var original = console.error;
console.error = function () {
	window.__forumErrors.push(Array.prototype.slice.call(arguments).join(' '));
	return original.apply(console, arguments);
};
JS;

	/** @var array */
	private $ids;

	public function _before(WebDriverTester $I)
	{
		$I->haveForumPluginInstalled();
		$I->haveForumCsrfMode(0);

		$I->haveUserClass(\Helper\ForumFixture::CLASS_MOD_A, 'fixture_mod_a');
		$I->haveUserClass(\Helper\ForumFixture::CLASS_MOD_B, 'fixture_mod_b');

		$this->ids = $I->haveForumStructure();

		$this->ids['alice'] = $I->haveForumMember('wdalice');
		$I->haveForumMember('wdmoda', '253,'.\Helper\ForumFixture::CLASS_MOD_A);

		$I->purgeForumPermCache();
	}

	public function _after(WebDriverTester $I)
	{
		$I->restoreSitePrefs();
		$I->haveForumCsrfMode('default');
		$I->dropForumProbe();
	}

	/**
	 * The control for the two below: the confirmed delete has to work, or
	 * "Cancel left the thread alone" would pass on a route that deletes nothing
	 * whatever the visitor answers.
	 */
	public function confirmingADeleteStillDeletesTheThread(WebDriverTester $I)
	{
		$I->amSignedInAs('wdmoda');
		$I->amOnPage('/e107_plugins/forum/forum_viewforum.php?id='.$this->ids['forumA']);

		$this->clickDeleteLink($I, $this->ids['threadA']);
		$I->acceptPopup();

		$threadId = $this->ids['threadA'];
		\Test\Poll::until(function () use ($I, $threadId)
		{
			return $I->grabNumRecords('e107_forum_thread', array('thread_id' => $threadId)) === 0;
		}, 10);

		$I->dontSeeInDatabase('e107_forum_thread', array('thread_id' => $this->ids['threadA']));
	}

	/**
	 * Cancel means cancel.
	 */
	public function cancellingADeleteLeavesTheThreadAlone(WebDriverTester $I)
	{
		$I->amSignedInAs('wdmoda');
		$I->amOnPage('/e107_plugins/forum/forum_viewforum.php?id='.$this->ids['forumA']);

		$I->executeJS(self::COUNT_AJAX);
		$this->clickDeleteLink($I, $this->ids['threadA']);
		$I->cancelPopup();

		$I->assertEquals(0, $I->executeJS('return window.__forumAjax;'),
			'Cancel must send nothing, or the rows below would only be there because the request was still in flight');
		$I->seeInDatabase('e107_forum_thread', array('thread_id' => $this->ids['threadA']));
		$I->seeInDatabase('e107_forum_post', array('post_id' => $this->ids['postA']));
	}

	/**
	 * One click, one request.
	 *
	 * attachBehaviors() runs again after every successful track and quick
	 * reply, which is what made the handlers pile up; calling it here is that
	 * same call, without needing a successful round trip first. Counted at the
	 * point jQuery.ajax is invoked, so nothing depends on how fast the server
	 * answers.
	 */
	public function reattachingBehavioursDoesNotDoubleTheRequest(WebDriverTester $I)
	{
		$this->openThreadAsMember($I);
		$I->seeElement('#forum-track-button');

		$I->executeJS('e107.attachBehaviors();');
		$I->executeJS(self::COUNT_AJAX);

		$I->click('#forum-track-button');
		$I->waitForJS('return window.__forumAjax >= 1;', 10);

		$I->assertEquals(1, $I->executeJS('return window.__forumAjax;'),
			'one click on the track button should send exactly one request');
	}

	/**
	 * TinyMCE loaded, but not on the quick-reply box.
	 *
	 * tinymce.get() answers null for a field it is not attached to, and the
	 * handler called getContent() on that answer for every action on the page.
	 * The stub is that exact condition and nothing more.
	 */
	public function anActionStillFiresWhenTinymceHasNoQuickReplyEditor(WebDriverTester $I)
	{
		$this->openThreadAsMember($I);

		$I->executeJS('window.tinymce = { get: function () { return null; } };');
		$I->executeJS(self::COUNT_AJAX);

		$I->click('#forum-track-button');
		$I->waitForJS('return window.__forumAjax >= 1;', 10);

		$I->assertEquals(1, $I->executeJS('return window.__forumAjax;'),
			'the click should still reach the server with no editor on the page');
	}

	/**
	 * A request that fails has to say so somewhere, and leave its control usable for another try.
	 */
	public function aFailedRequestLeavesATraceAndTheControlWorksAgain(WebDriverTester $I)
	{
		$this->openThreadAsMember($I);

		// The handler posts to whatever the element's src names, so pointing it
		// at nothing is the shortest honest failure.
		$I->executeJS("document.getElementById('forum-track-button')"
			." .setAttribute('src', '/e107_tests_no_such_endpoint.php');");
		$I->executeJS(self::CAPTURE_ERRORS);
		$I->executeJS(self::COUNT_AJAX);

		$I->click('#forum-track-button');

		$I->waitForJS('return window.__forumErrors.length > 0;', 10);

		$I->click('#forum-track-button');

		$I->waitForJS('return window.__forumAjax >= 2;', 10);
	}

	/**
	 * Quick Reply is an input, so once it is disabled the browser itself refuses the second click.
	 */
	public function aSecondClickWhileTheQuickReplyIsPendingSendsNothing(WebDriverTester $I)
	{
		$selector = "input[data-forum-action='quickreply']";

		$this->openThreadAsMember($I);
		$I->fillField('#forum-quickreply-text', 'sent once');
		$I->executeJS(self::COUNT_AJAX);
		$I->executeJS(self::HOLD_REQUESTS);

		$this->clickThroughDom($I, $selector);
		$I->assertTrue($I->executeJS('return document.querySelector("'.$selector.'").disabled;'),
			'Quick Reply should be disabled while its request is pending');
		$this->clickThroughDom($I, $selector);

		$I->assertEquals(1, $I->executeJS('return window.__forumAjax;'),
			'a second click on Quick Reply while the first is pending should send nothing');
	}

	/**
	 * A link cannot be disabled, so the handler itself has to refuse the second click.
	 */
	public function aSecondClickWhileTheTrackIsPendingSendsNothing(WebDriverTester $I)
	{
		$this->openThreadAsMember($I);
		$I->executeJS(self::COUNT_AJAX);
		$I->executeJS(self::HOLD_REQUESTS);

		$this->clickThroughDom($I, '#forum-track-button');
		$this->clickThroughDom($I, '#forum-track-button');

		$I->assertEquals(1, $I->executeJS('return window.__forumAjax;'),
			'a second click on the track button while the first is pending should send nothing');
	}

	/**
	 * A double click is one click, even where the first click's request is over before the second click lands.
	 */
	public function aDoubleClickOnTheTrackSendsOneRequest(WebDriverTester $I)
	{
		$this->openThreadAsMember($I);
		$I->executeJS(self::COUNT_AJAX);
		$I->executeJS(self::COMPLETE_REQUESTS_AT_ONCE);

		$I->doubleClick('#forum-track-button');

		$I->assertEquals(1, $I->executeJS('return window.__forumAjax;'),
			'a double click on the track button should send one request, not one per click');
	}

	/**
	 * The mis-click the carry-over exists for: something typed into the quick
	 * reply box, then Post Reply, which was plain GET navigation and dropped it.
	 *
	 * The one case here that lifts the csrf_enforce pin. It asserts a presence
	 * rather than an absence, so a token-related refusal reds it instead of
	 * passing it, and the harness serves plain HTTP from a non-loopback host,
	 * where 'default' degrades to a mode that publishes a token. That makes it
	 * the only coverage the token append has.
	 */
	public function postReplyCarriesTheQuickReplyTextIntoTheFullForm(WebDriverTester $I)
	{
		$typed = 'carried across by the mis-click';

		$I->haveForumCsrfMode('default');

		$this->openThreadAsMember($I);

		$I->fillField('#forum-quickreply-text', $typed);
		$this->clickPostReply($I);

		$I->seeInCurrentUrl('f=rp');
		$I->seeInField("textarea[name='post']", $typed);
	}

	/**
	 * @example {"bbcode": "p"}
	 * @example {"bbcode": "textarea"}
	 */
	public function theQuickReplyIsReadBesideABbcodeWithItsId(WebDriverTester $I, \Codeception\Example $example)
	{
		$typed = 'typed into the box';

		$I->haveForumPost('['.$example['bbcode'].'=id=forum-quickreply-text]elsewhere[/'.$example['bbcode'].']', $this->ids['threadA'], $this->ids['forumA'], $this->ids['alice']);
		$I->amSignedInAs('wdalice');
		$I->amOnPage('/e107_plugins/forum/forum_viewtopic.php?id='.$this->ids['threadA']);
		$I->seeElementInDOM($example['bbcode'].'#forum-quickreply-text');

		$I->fillField("form textarea[name='post']", $typed);
		$this->clickPostReply($I);

		$I->seeInField("textarea[name='post']", $typed);
	}

	public function theQuickReplyIsReadBesideABoxInAPollsForm(WebDriverTester $I)
	{
		$typed = 'typed into the box';

		$I->haveForumPost('[textarea id=forum-quickreply-text]elsewhere[/textarea]', $this->ids['threadA'], $this->ids['forumA'], $this->ids['alice']);
		$I->amSignedInAs('wdalice');
		$I->amOnPage('/e107_plugins/forum/forum_viewtopic.php?id='.$this->ids['threadA']);
		$I->executeJS('var box = document.querySelector("textarea#forum-quickreply-text"); var form = document.createElement("form");'
			.' box.parentNode.insertBefore(form, box); form.appendChild(box);');

		$I->fillField("textarea[name='post']", $typed);
		$this->clickPostReply($I);

		$I->seeInField("textarea[name='post']", $typed);
	}

	public function aBoxInAPostStaysOutOfItsReport(WebDriverTester $I)
	{
		$post = $I->haveForumPost('[textarea=name=split_thread]1[/textarea]', $this->ids['threadA'], $this->ids['forumA'], $this->ids['alice']);
		$I->amSignedInAs('wdalice');
		$I->amOnPage('/e107_plugins/forum/forum_post.php?f=report&id='.$this->ids['threadA'].'&post='.$post);
		$I->seeElementInDOM('form textarea[name=split_thread]');

		$I->assertSame(array(false, true), $I->executeJS('var fields = new FormData(document.querySelector("[name=report_thread]").form);'
			.' return [fields.has("split_thread"), fields.has("report_add")];'));
	}

	/**
	 * @example {"paragraph": "id=tinymce"}
	 * @example {"paragraph": "class=e-wysiwyg&id=forum-quickreply-text"}
	 */
	public function theQuickReplysEditorStartsOnItsBoxWhateverATopicHolds(WebDriverTester $I, \Codeception\Example $example)
	{
		$I->haveSitePrefUntilAfter('wysiwyg', 1);
		$I->havePluginPrefUntilAfter('forum', 'quickreply', 'wysiwyg');
		$I->havePluginPrefUntilAfter('forum', 'editor', 'tinymce4');
		$I->haveForumPost('[p='.$example['paragraph'].']elsewhere[/p]', $this->ids['threadA'], $this->ids['forumA'], $this->ids['alice']);

		$I->amSignedInAs();
		$I->amOnPage('/e107_plugins/forum/forum_viewtopic.php?id='.$this->ids['threadA']);
		$I->seeInSource('elsewhere');
		$I->waitForEditor('forum-quickreply-text');

		$I->assertSame('TEXTAREA', $I->executeJS("return tinymce.get('forum-quickreply-text').getElement().nodeName;"));
	}

	/**
	 * An empty box has nothing to carry, so the link is followed as the link it
	 * looks like, which is what it did before any of this.
	 */
	public function postReplyWithAnEmptyQuickReplyIsPlainNavigation(WebDriverTester $I)
	{
		$this->openThreadAsMember($I);

		$this->clickPostReply($I);

		$I->seeInCurrentUrl('f=rp');
		$I->seeInField("textarea[name='post']", '');
	}

	/**
	 * @param WebDriverTester $I
	 */
	private function openThreadAsMember(WebDriverTester $I)
	{
		$I->amSignedInAs('wdalice');
		$I->amOnPage('/e107_plugins/forum/forum_viewtopic.php?id='.$this->ids['threadA']);
	}

	/**
	 * @param WebDriverTester $I
	 */
	private function clickPostReply(WebDriverTester $I)
	{
		$this->clickThroughDom($I, "a[data-forum-action='postreply']");
		\Test\Poll::until(function () use ($I)
		{
			return strpos($I->grabFromCurrentUrl(), 'f=rp') !== false;
		}, 10);
	}

	/**
	 * The link sits in a closed dropdown, so it is clicked through the DOM
	 * rather than by pointer. The click event is the same one a visitor
	 * produces, which is all these tests are about.
	 *
	 * @param WebDriverTester $I
	 * @param int $threadId
	 */
	private function clickDeleteLink(WebDriverTester $I, $threadId)
	{
		// Localise a miss: on the forum page at all, seeing the thread, and
		// seeing it as someone who may moderate it.
		$I->see('Fixture Forum A');
		$I->see('Fixture Thread A');
		$this->clickThroughDom($I, "a[data-forum-action='delete'][data-forum-thread='".(int) $threadId."']");
	}

	/**
	 * @param WebDriverTester $I
	 * @param string $selector a CSS selector written without double quotes
	 */
	private function clickThroughDom(WebDriverTester $I, $selector)
	{
		$I->seeElementInDOM($selector);
		$I->executeJS("document.querySelector(\"".$selector."\").click();");
	}
}
