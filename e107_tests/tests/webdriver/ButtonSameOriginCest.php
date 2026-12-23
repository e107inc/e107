<?php

/**
 * The comment, forum and rating buttons send their request to the address in their own markup, and only when it is on this site.
 */
class ButtonSameOriginCest
{
	public function _before(WebDriverTester $I)
	{
		$I->haveForumPluginInstalled();
	}

	public function _after(WebDriverTester $I)
	{
		$I->dropForumProbe();
	}

	/**
	 * @dataProvider buttons
	 */
	public function aButtonAsksThisSiteOnly(WebDriverTester $I, \Codeception\Example $example)
	{
		$I->amSignedInAs();
		$I->amOnPage($example['page']);
		$I->startRecordingRequests();
		$I->executeJS("window.__scripts = []; new MutationObserver(function (changes) { changes.forEach(function (change) { change.addedNodes.forEach(function (node) { if (node.src) { window.__scripts.push(node.src); } }); }); }).observe(document, {childList: true, subtree: true});");

		foreach (array('http://elsewhere.example/plain', 'http://elsewhere.example/query?', '/on-this-site') as $address)
		{
			$this->press($I, $example['button'], $address);
		}

		$opened = $I->grabRequestsOpened();
		$I->assertStringContainsString('/on-this-site', $opened);
		$I->assertStringNotContainsString('elsewhere.example', $opened);
		$I->assertSame('', $I->executeJS("return window.__scripts.join(' ');"));
	}

	/**
	 * @dataProvider buttons
	 */
	public function theAnswerIsReadAsData(WebDriverTester $I, \Codeception\Example $example)
	{
		$I->haveProbe('button-probe.js', 'window.__button = 1;');
		$I->amSignedInAs();
		$I->amOnPage($example['page']);
		$I->startRecordingRequests();

		$this->press($I, $example['button'], '/button-probe.js?x=?');
		$I->waitForRequestsEnded(1);

		$I->assertStringContainsString('/button-probe.js', $I->grabRequestsOpened());
		$I->assertNull($I->executeJS('return window.__button === undefined ? null : window.__button;'));
	}

	public function aRequestThatReadsItsAnswerThroughDoneGetsIt(WebDriverTester $I)
	{
		$I->haveProbe('button-probe.html', '100');
		$I->amOnPage('/index.php');

		$I->executeJS("jQuery.ajax({ url: '/button-probe.html', sameOriginOnly: true }).done(function (answer) { window.__answer = answer; });");

		$I->waitForJS("return window.__answer === '100';", 10);
	}

	/**
	 * A site behind a proxy may print its own address with http on a page it serves over https.
	 *
	 * @env tls
	 * @dataProvider buttons
	 */
	public function anHttpsPageAsksItsOwnHttpAddressOverHttps(WebDriverTester $I, \Codeception\Example $example)
	{
		$I->amSignedInAs();
		$I->amOnPage($example['page']);
		$I->startRecordingRequests();
		$host = $I->executeJS('return window.location.host;');

		foreach (array("http://$host:81/other-port", "http://$host.elsewhere.example/other-host", "http://$host@elsewhere.example/other-user", "http://$host/on-this-site") as $address)
		{
			$this->press($I, $example['button'], $address);
		}

		$opened = $I->grabRequestsOpened();
		$I->assertStringContainsString("https://$host/on-this-site", $opened);
		$I->assertStringNotContainsString('http://', $opened);
		$I->assertStringNotContainsString('/other-', $opened);
	}

	/**
	 * @env tls
	 */
	public function aPostToThisSitesHttpAddressCarriesTheToken(WebDriverTester $I)
	{
		$I->amSignedInAs();
		$I->amOnPage('/e107_admin/admin.php');

		$I->executeJS("var send = XMLHttpRequest.prototype.send; XMLHttpRequest.prototype.send = function (body) { window.__body = String(body); return send.apply(this, arguments); }; jQuery.ajax({ type: 'POST', url: 'http://' + window.location.host + '/index.php', data: { a: 1 } });");

		$I->assertStringContainsString('e-token=', $I->executeJS('return window.__body;'));
	}

	private function press(WebDriverTester $I, $button, $address)
	{
		$I->executeJS(
			"jQuery('#same-origin').remove(); jQuery('body').append(jQuery('<div id=\"same-origin\"></div>').html(arguments[0])); e107.attachBehaviors(); document.querySelector('#same-origin > *').click();",
			array(sprintf($button, $address))
		);
	}

	protected function buttons()
	{
		$front = '/e107_plugins/forum/forum.php';

		return array(
			'submit'    => array('page' => $front, 'button' => '<button type="button" class="e-comment-submit" data-pid="0" data-target="%s">b</button>'),
			'reply'     => array('page' => $front, 'button' => '<a id="e-comment-reply-9" class="e-comment-reply" data-target="%s">b</a>'),
			'edit'      => array('page' => $front, 'button' => '<input type="button" id="e-comment-edit-save-9" class="e-comment-edit-save" data-target="%s">'),
			'delete'    => array('page' => $front, 'button' => '<a id="e-comment-delete-9" class="e-comment-delete" data-target="%s">b</a>'),
			'approve'   => array('page' => $front, 'button' => '<a id="e-comment-approve-9" class="e-comment-approve" data-target="%s">b</a>'),
			'thumb'     => array('page' => $front, 'button' => '<a class="e-rate-thumb" href="%s">b</a>'),
			'forum'     => array('page' => $front, 'button' => '<a href="#" data-forum-action="stick" src="%s">b</a>'),
			'dashboard' => array('page' => '/e107_admin/admin.php', 'button' => '<button type="button" data-comment-action="approve" data-comment-id="9" data-target="%s">b</button>'),
		);
	}
}
