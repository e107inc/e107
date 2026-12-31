<?php

/** A Delete, data-confirm or .e-confirm control drawn after the page loaded asks "Are you sure?", and Cancel stops its other handlers; an .e-ajax one still asks once (#7439). */
class ConfirmAsksOnNewContentCest
{
	use \Test\MarkupPages;

	const WELCOME_MESSAGES = '/e107_admin/wmessage.php?mode=main&action=list';
	const QUESTION = 'Are you sure?';
	const ANSWER = 'confirmasks-answer.json';
	const HISTORY_PROBE = 'e107_tests_confirm_asks_history.php';
	const TIMEOUT = 15;

	/** @var bool */
	private $hasHistoryTable = false;

	public function _after(\WebDriverTester $I)
	{
		if($this->hasHistoryTable)
		{
			$I->probe('act=drop');
			$this->hasHistoryTable = false;
		}
	}

	public function deleteAsksOnTheRowsTheListLoadedWith(\WebDriverTester $I)
	{
		$this->haveHistoryTable($I);
		$message = $this->haveWelcomeMessage($I, 'confirmasked');
		$I->amSignedInAs();
		$I->amOnPage(self::WELCOME_MESSAGES);

		$this->onlyAYesDeletes($I, $message);
	}

	public function deleteAsksOnTheRowsTheSearchBoxDrew(\WebDriverTester $I)
	{
		$this->haveHistoryTable($I);
		$message = $this->haveWelcomeMessage($I, 'confirmasked');
		$other = $this->haveWelcomeMessage($I, 'confirmleftout');
		$I->amSignedInAs();
		$I->amOnPage(self::WELCOME_MESSAGES);
		$this->searchTheListFor($I, 'confirmasked', $message, $other);

		$this->onlyAYesDeletes($I, $message);
	}

	/**
	 * @example ["<a id='%s' href='#asked' data-confirm='Are you sure?'>x</a>"]
	 * @example ["<a id='%s' href='#asked' class='e-confirm' title='Are you sure?'>x</a>"]
	 * @example ["<button id='%s' type='button' class='delete' data-confirm='Are you sure?'>x</button>"]
	 */
	public function cancelStopsTheControlsOtherHandlers(\WebDriverTester $I, \Codeception\Example $example)
	{
		$this->openPageWithLoadedAndAdded($I, $example[0]);

		foreach(array('loaded', 'added') as $id)
		{
			$this->answerQuestionsWith($I, false);
			$I->click('#'.$id);
			$I->assertSame(array(array(self::QUESTION), 0), $I->executeJS('return [window.__asked, window.__acted];'), 'the '.$id.' control, cancelled');
		}

		foreach(array('loaded', 'added') as $n => $id)
		{
			$this->answerQuestionsWith($I, true);
			$I->click('#'.$id);
			$I->assertSame(array(array(self::QUESTION), $n + 1), $I->executeJS('return [window.__asked, window.__acted];'), 'the '.$id.' control, accepted');
		}
	}

	public function anEAjaxLinkAddedToThePageAsksOnce(\WebDriverTester $I)
	{
		$I->haveProbe(self::ANSWER, '[]');
		$this->openPageWithLoadedAndAdded($I, "<a id='%s' class='e-ajax' data-ajax-type='GET' href='/".self::ANSWER."#nowhere' data-confirm='".self::QUESTION."'>x</a>");
		$I->startRecordingRequests();

		foreach(array(false, true) as $sent => $answer)
		{
			$this->answerQuestionsWith($I, $answer);
			$I->click('#added');
			$I->assertSame(array(array(self::QUESTION), $sent), $I->executeJS('return [window.__asked, window.__opened.length];'), 'answered '.json_encode($answer));
		}

		$I->waitForRequestsEnded(1);
	}

	/**
	 * Create the table a delete is archived in, which the suite's v2.3.0 dump lacks; {@see ConfirmAsksOnNewContentCest::_after()} drops it.
	 *
	 * @param \WebDriverTester $I
	 * @return void
	 */
	private function haveHistoryTable(\WebDriverTester $I)
	{
		$I->haveProbe(self::HISTORY_PROBE, '<?php
require_once(__DIR__."/class2.php");
'.\Helper\ProbeGuard::MARKER.'
require_once(e_HANDLER."db_verify_class.php");
if($_GET["act"] === "drop")
{
	e107::getDb()->execute("DROP TABLE IF EXISTS `".MPREFIX."admin_history`");
}
else
{
	$verify = new db_verify();
	$verify->runFix(array("core" => array("admin_history" => array("all" => array("create")))));
}
echo "PROBE_OK";
');
		$I->probe('act=create');
		$this->hasHistoryTable = true;
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $title
	 * @return int its id
	 */
	private function haveWelcomeMessage(\WebDriverTester $I, $title)
	{
		return (int) $I->haveInDatabase('e107_generic', array(
			'gen_type'      => 'wmessage',
			'gen_datestamp' => time(),
			'gen_user_id'   => 1,
			'gen_ip'        => $title,
			'gen_intdata'   => 0,
			'gen_chardata'  => 'Hello.',
		));
	}

	/**
	 * Type $title into the list's search box and wait until it has drawn the rows again: $message's new, $other's gone.
	 *
	 * @param \WebDriverTester $I
	 * @param string $title
	 * @param int $message
	 * @param int $other
	 * @return void
	 */
	private function searchTheListFor(\WebDriverTester $I, $title, $message, $other)
	{
		$I->seeElement($this->deleteButton($other));
		$I->executeJS('document.querySelector(arguments[0]).setAttribute("data-e107-tests-loaded", "1");', array($this->deleteButton($message)));
		$I->fillField('#searchquery', $title);
		$I->waitForJS('return document.querySelector('.json_encode($this->deleteButton($message).':not([data-e107-tests-loaded])').') !== null'
			.' && document.querySelector('.json_encode($this->deleteButton($other)).') === null'
			.' && document.querySelector("#admin-ui-list-filter .indicator").style.display === "none";', self::TIMEOUT);
	}

	/**
	 * Press the message's Delete button and answer No, then Yes; each press asks once.
	 *
	 * @param \WebDriverTester $I
	 * @param int $message
	 * @return void
	 */
	private function onlyAYesDeletes(\WebDriverTester $I, $message)
	{
		$this->answerQuestionsWith($I, false);
		$I->click($this->deleteButton($message));
		$I->assertSame(array('messages left' => 1, 'asked' => array(self::QUESTION)), array(
			'messages left' => (int) $I->grabNumRecords('e107_generic', array('gen_id' => $message)),
			'asked'         => $I->executeJS('return window.__asked || [];'),
		), 'Delete, answered No');

		$I->executeJS('window.confirm = window.__nativeConfirm;');
		$I->click($this->deleteButton($message));
		$I->seeInPopup(self::QUESTION);
		$I->acceptPopup();
		\Test\Poll::until(function () use ($I, $message)
		{
			return (int) $I->grabNumRecords('e107_generic', array('gen_id' => $message)) === 0;
		}, self::TIMEOUT);
		$I->dontSeeInDatabase('e107_generic', array('gen_id' => $message));
	}

	/**
	 * @param int $message
	 * @return string
	 */
	private function deleteButton($message)
	{
		return 'button[name="etrigger_delete['.$message.']"]';
	}

	/**
	 * Open a public page holding the control as #loaded, then add it again as #added and attach the behaviours twice; window.__acted counts the clicks another handler on either saw.
	 *
	 * @param \WebDriverTester $I
	 * @param string $control its HTML, with %s for the id
	 * @return void
	 */
	private function openPageWithLoadedAndAdded(\WebDriverTester $I, $control)
	{
		$I->amOnPage('/page.php?id='.$this->havePage($I, '<p id="controls">'.sprintf($control, 'loaded').'</p>'));
		$I->executeJS('document.getElementById("controls").insertAdjacentHTML("beforeend", arguments[0]); e107.attachBehaviors(); e107.attachBehaviors();', array(' '.sprintf($control, 'added')));
		$I->executeJS("window.__acted = 0; jQuery('#loaded, #added').on('click', function () { window.__acted++; });");
	}

	/**
	 * Answer every confirm() from now on with $answer, and list what each asked in window.__asked.
	 *
	 * @param \WebDriverTester $I
	 * @param bool $answer
	 * @return void
	 */
	private function answerQuestionsWith(\WebDriverTester $I, $answer)
	{
		$I->executeJS('window.__nativeConfirm = window.__nativeConfirm || window.confirm; window.__asked = []; window.confirm = function (question) { window.__asked.push(question); return '.json_encode($answer).'; };');
	}
}
