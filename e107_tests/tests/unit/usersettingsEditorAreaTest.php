<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A signature and a rich-text extended field saved through the member's own settings page without touching them keep their stored texts, and their text areas say so; in a booted child as the CLI main admin on their own settings, with the editor preference on and no other extended field required.
 */
class usersettingsEditorAreaTest extends \Test\Unit
{
	use \Test\EditorAreas;
	use \Test\ExtendedEditorFields;

	/** What the settings save stored as a signature, before it kept an untouched text, for the corpus's font body posted, and for it with "red text" edited to "edited text" in the form. */
	const SIGNATURE_AS_BEFORE = '[html]A paragraph with red text in it.[/html]';

	const EDITED_SIGNATURE_AS_BEFORE = '[html]A paragraph with edited text in it.[/html]';

	/** @var callable puts the stored core preferences back */
	private $restorePrefs;

	/** @var string the signature found before the test */
	private $signatureWas;

	/** @var array|null the extended row found before the test */
	private $extendedWas;

	/** @var string[] the names of the extended fields required before the test */
	private $requiredWere;

	protected function _before()
	{
		$this->restorePrefs = $this->keepStoredCorePrefs();
		$this->signatureWas = $this->storedSignature();
		$this->extendedWas = e107::getDb()->createQueryBuilder()->select('*')->from('user_extended')->where('user_extended_id', USERID)->fetchRow();
		$this->requiredWere = array_column(e107::getDb()->createQueryBuilder()->select('user_extended_struct_name')->from('user_extended_struct')->where('user_extended_struct_required', 1)->fetchAll(), 'user_extended_struct_name');
		$this->haveRequired($this->requiredWere, 0);
		self::addRichTextField(2);
	}

	protected function _after()
	{
		$this->haveRequired($this->requiredWere, 1);
		self::removeExtendedFields();
		e107::getDb()->createQueryBuilder()->delete('user_extended')->where('user_extended_id', USERID)->execute();

		if($this->extendedWas)
		{
			e107::getDb()->createQueryBuilder()->insert('user_extended')->values($this->extendedWas)->execute();
		}

		$this->haveSignature($this->signatureWas);
		call_user_func($this->restorePrefs);
	}

	/**
	 * @dataProvider viewers
	 * @param string $viewer
	 */
	public function testTheSignatureAndARichTextFieldSavedUntouchedKeepTheirStoredTexts($viewer)
	{
		$this->haveTexts(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'));

		self::assertSaveAccepted($this->save($this->form($viewer), $viewer));

		self::assertSame(array(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font')), $this->storedTexts());
	}

	public function testAnEditedSignatureIsStoredAsBeforeAndTheUntouchedFieldIsKept()
	{
		$this->haveTexts(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'));
		$form = $this->form();

		$this->save(array('signature' => str_replace('red text', 'edited text', $form['signature'])) + $form);

		self::assertSame(array(self::EDITED_SIGNATURE_AS_BEFORE, \Test\EditorCorpus::stored('font')), $this->storedTexts());
	}

	public function testAnEditedRichTextFieldIsStoredAsBeforeAndTheUntouchedSignatureIsKept()
	{
		$this->haveTexts(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'));
		$form = $this->form();
		$form['ue'][\Test\EditorFixtures::EXTENDED_COLUMN] = str_replace('red text', 'edited text', $form['ue'][\Test\EditorFixtures::EXTENDED_COLUMN]);

		$this->save($form);

		self::assertSame(array(\Test\EditorCorpus::stored('font'), \Test\EditorFixtures::FONT_EDITED_FILTERED), $this->storedTexts());
	}

	public function testTextsTheRequestListsAsUntouchedKeepTheirStoredTextsAndTheListIsStoredNowhere()
	{
		$this->haveTexts(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'));
		$form = $this->form();
		$form['ue'][\Test\EditorFixtures::EXTENDED_COLUMN] = 'Something else altogether';

		self::assertSaveAccepted($this->save(array('e-untouched' => array('signature', \Test\EditorFixtures::EXTENDED_BOX, 'k4w2-listed'), 'signature' => 'Something else altogether') + $form));

		self::assertSame(array(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font')), $this->storedTexts());
		self::assertListStoredNowhere(USERID, 'k4w2-listed');
	}

	public function testAListedFieldThatIsNoEditorAreaIsSavedAsPosted()
	{
		self::addPlainField();
		$this->haveTexts(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'));
		self::haveMotto(USERID, 'Stored motto');
		$form = $this->form();
		self::assertSame('Stored motto', $form['ue'][\Test\EditorFixtures::EXTENDED_PLAIN_COLUMN]);
		$form['ue'][\Test\EditorFixtures::EXTENDED_PLAIN_COLUMN] = 'Posted motto';

		$this->save(array('e-untouched' => array('ue['.\Test\EditorFixtures::EXTENDED_PLAIN_COLUMN.']')) + $form);

		self::assertSame('Posted motto', self::storedMotto(USERID));
	}

	public function testAListOfUntouchedAreasKeepsNothingWhereNoTextIsStored()
	{
		$this->haveTexts('', '');
		$form = $this->form();
		$form['ue'][\Test\EditorFixtures::EXTENDED_COLUMN] = \Test\EditorCorpus::stored('font');

		$this->save(array('e-untouched' => array('signature', \Test\EditorFixtures::EXTENDED_BOX), 'signature' => \Test\EditorCorpus::stored('font')) + $form);

		self::assertSame(array(self::SIGNATURE_AS_BEFORE, \Test\EditorFixtures::FONT_FILTERED), $this->storedTexts());
	}

	public function testAnEditorAreaIsMarkedOnlyWhereItShowsAStoredText()
	{
		$this->haveTexts(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'));
		$page = $this->page();

		self::assertTrue($this->marked($page, 'signature'), 'the signature is stored');
		self::assertTrue($this->marked($page, \Test\EditorFixtures::EXTENDED_BOX), 'the field is stored');

		$this->haveTexts('', '');
		$page = $this->page();

		self::assertFalse($this->marked($page, 'signature'), 'no signature is stored');
		self::assertFalse($this->marked($page, \Test\EditorFixtures::EXTENDED_BOX), 'the field is stored empty');
	}

	/**
	 * @dataProvider textsShownOtherwise
	 * @param string $text
	 * @param string $default
	 * @param string $shown
	 */
	public function testARichTextFieldWhoseBoxShowsOtherThanItsStoredTextIsNotMarkedAndIsSavedAsBefore($text, $default, $shown)
	{
		self::haveFieldDefault($default);

		foreach(array('not listed' => array(), 'listed' => array('e-untouched' => array(\Test\EditorFixtures::EXTENDED_BOX))) as $listed => $list)
		{
			$this->haveTexts(\Test\EditorCorpus::stored('font'), $text);
			$form = $this->form();
			self::assertSame($shown, $form['ue'][\Test\EditorFixtures::EXTENDED_COLUMN], 'precondition: the box shows that');
			self::assertFalse($this->marked($this->page(), \Test\EditorFixtures::EXTENDED_BOX));

			$this->save($list + $form);

			self::assertSame(array(\Test\EditorCorpus::stored('font'), $shown), $this->storedTexts(), $listed);
		}
	}

	public function testStoredZerosAreNeitherMarkedNorKeptAndTheirUntouchedSaveStoresWhatItStoredBefore()
	{
		foreach(array('not listed' => array(), 'listed' => array('e-untouched' => array('signature', \Test\EditorFixtures::EXTENDED_BOX))) as $listed => $list)
		{
			$this->haveTexts('0', '0');
			$page = $this->page();

			$this->save($list + $this->extendedFieldForm($page, 'signature'));

			self::assertSame(array(false, false), array($this->marked($page, 'signature'), $this->marked($page, \Test\EditorFixtures::EXTENDED_BOX)), $listed);
			self::assertSame(array('0', ''), $this->storedTexts(), $listed);
		}
	}

	public function testAStoredTextHoldingChr1IsMarkedAndAnUntouchedSaveKeepsIt()
	{
		$text = "[html]<p>Sto\x01red.</p>[/html]";

		foreach(array('not listed' => array(), 'listed' => array('e-untouched' => array(\Test\EditorFixtures::EXTENDED_BOX))) as $listed => $list)
		{
			$this->haveTexts(\Test\EditorCorpus::stored('font'), $text);
			$form = $this->form();
			self::assertSame('[html]<p>Stored.</p>[/html]', $form['ue'][\Test\EditorFixtures::EXTENDED_COLUMN], 'precondition: the box shows the text without chr(1)');
			self::assertTrue($this->marked($this->page(), \Test\EditorFixtures::EXTENDED_BOX));

			self::assertSaveAccepted($this->save($list + $form));

			self::assertSame(array(\Test\EditorCorpus::stored('font'), $text), $this->storedTexts(), $listed);
		}
	}

	public function testTheFormRedrawnWithWhatWasPostedAfterARefusedSaveIsNotMarked()
	{
		$this->haveTexts(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'));
		$form = $this->form();
		$form['ue']['keepsUntouched'] = '1';

		$answer = $this->save(array('username' => 'x', 'signature' => 'An edited signature', 'keepsUntouched' => '1') + $form);

		self::assertStringContainsString('>An edited signature</textarea>', $this->textArea($answer, 'signature'), 'precondition: the save was refused and the form shows what was posted');
		self::assertFalse($this->marked($answer, 'signature'));
		self::assertFalse($this->marked($answer, \Test\EditorFixtures::EXTENDED_BOX));
	}

	public function testThePageThatAnswersASaveShowsTheTextsNowStored()
	{
		$this->haveTexts(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'));
		$form = $this->form();

		$answer = $this->save(array('signature' => str_replace('red text', 'edited text', $form['signature'])) + $form);
		$page = $this->page();

		foreach(array('signature', \Test\EditorFixtures::EXTENDED_BOX) as $name)
		{
			self::assertSame($this->textArea($page, $name), $this->textArea($answer, $name));
			self::assertTrue($this->marked($answer, $name), $name.' is stored');
		}
	}

	public function testATemplateCannotMarkAFieldOfTheSignupForm()
	{
		$fields = $this->outputOfBootedCli(self::editorSeed()."\$_POST['ue'] = array(".var_export(\Test\EditorFixtures::EXTENDED_COLUMN, true)." => 'A text'); echo e107::getScBatch('signup')->sc_signup_extended_user_fields(array('keepsUntouched' => 1)); ");

		self::assertStringContainsString('>A text</textarea>', $fields, 'precondition: the field is drawn with what was posted');
		self::assertFalse($this->marked($fields, \Test\EditorFixtures::EXTENDED_BOX));
	}

	/**
	 * @param string $signature
	 * @param string $field
	 */
	private function haveTexts($signature, $field)
	{
		$this->haveSignature($signature);
		e107::getDb()->createQueryBuilder()->delete('user_extended')->where('user_extended_id', USERID)->execute();
		e107::getDb()->createQueryBuilder()->insert('user_extended')->values(array('user_extended_id' => USERID, 'user_hidden_fields' => '', \Test\EditorFixtures::EXTENDED_COLUMN => $field))->execute();
	}

	/**
	 * @param string[] $names extended fields
	 * @param int $required the required setting each is given
	 */
	private function haveRequired(array $names, $required)
	{
		if($names)
		{
			e107::getDb()->createQueryBuilder()->update('user_extended_struct')->set('user_extended_struct_required', $required)->whereIn('user_extended_struct_name', $names)->execute();
		}
	}

	/**
	 * @param string $signature
	 */
	private function haveSignature($signature)
	{
		e107::getDb()->createQueryBuilder()->update('user')->set('user_signature', $signature)->where('user_id', USERID)->execute();
	}

	/**
	 * @return string
	 */
	private function storedSignature()
	{
		$row = e107::getDb()->createQueryBuilder()->select('user_signature')->from('user')->where('user_id', USERID)->fetchRow();

		return $row['user_signature'];
	}

	/**
	 * @return string[] the signature, then the extended field, as stored
	 */
	private function storedTexts()
	{
		$row = e107::getDb()->createQueryBuilder()->select(\Test\EditorFixtures::EXTENDED_COLUMN)->from('user_extended')->where('user_extended_id', USERID)->fetchRow();

		return array($this->storedSignature(), $row[\Test\EditorFixtures::EXTENDED_COLUMN]);
	}

	/**
	 * @param string $viewer PHP that makes the viewer one kind of viewer
	 * @return array what the settings form posts when nobody touches it
	 */
	private function form($viewer = '')
	{
		return $this->extendedFieldForm($this->page(null, $viewer), 'signature');
	}

	/**
	 * @param array $post
	 * @param string $viewer
	 * @return string the page that answers
	 */
	private function save(array $post, $viewer = '')
	{
		return $this->page(array('updatesettings' => 'Save') + $post, $viewer);
	}

	/**
	 * @param array|null $post what to post to the settings page, or null to fetch it
	 * @param string $seed PHP to run before the page
	 * @return string the page
	 */
	private function page($post = null, $seed = '')
	{
		$seed .= self::editorSeed()."e107::getConfig()->set('signature_access', e_UC_MEMBER); ".self::postSeed($post);

		return $this->openAdminPage('usersettings.php', '', '0', $seed, array('e_ADMIN_AREA' => false));
	}
}
