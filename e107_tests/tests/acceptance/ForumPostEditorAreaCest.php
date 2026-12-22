<?php

/**
 * A forum post saved from its edit form without touching it keeps its stored text where its author may post HTML, and only that form's text area says so; an edited post, and a post of any other author, is saved as before.
 */
class ForumPostEditorAreaCest
{
	/** A member's post, stored as the text they typed. */
	const TYPED = 'Look &lt;details open ontoggle=x&gt;y&lt;/details&gt; here a+b';

	const MARKED = "textarea[name=post][data-keeps-untouched='1']";

	/** A post whose author has no account, as master's ForumEditStorageCest plants it. */
	const GONE = 'Gone <img src=x data-feb=5> end';

	/** An edit holding markup, which a save filters by the class of the post's author. */
	const EDITED = 'Edited <b title=k4w2>bold</b> <img src=x data-feb=6> and [b]code[/b]';

	/** Where a site keeps its own class of the forum's post shortcodes. */
	const OWN_SHORTCODES = 'e107_core/override/shortcodes/batch/forum_post_shortcodes.php';

	/** @var array ids from {@see \Helper\ForumFixture::haveForumStructure()} */
	private $ids;

	/** @var int the member's post */
	private $membersPost;

	/** @var int the administrator's post */
	private $adminsPost;

	public function _before(AcceptanceTester $I)
	{
		$I->haveForumPluginInstalled();
		$this->ids = $I->haveForumStructure();
		$this->membersPost = $I->haveForumPost(self::TYPED, $this->ids['threadA'], $this->ids['forumA'], $I->haveForumMember('tfkeeps'));
		$this->adminsPost = $I->haveForumPost(\Test\EditorCorpus::stored('font'), $this->ids['threadA'], $this->ids['forumA'], 1);
		$I->purgeForumPermCache();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->dropForumProbe();
	}

	public function anAdministratorsPostSavedUntouchedKeepsItsStoredText(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->amOnPage($this->editForm($this->adminsPost));
		$I->seeElement(self::MARKED);

		$I->submitForm('#dataform', array(), 'update_reply');

		$I->assertSame(\Test\EditorCorpus::stored('font'), $this->stored($I, $this->adminsPost));
	}

	public function aTopicsFirstPostSavedUntouchedKeepsItsStoredText(AcceptanceTester $I)
	{
		$thread = $I->haveForumThread('Fixture Thread Kept', $this->ids['forumA'], 1);
		$first = $I->haveForumPost(\Test\EditorCorpus::stored('font'), $thread, $this->ids['forumA'], 1);
		$I->loginAsAdmin();
		$I->amOnPage(\Helper\ForumFixture::POST_FORM.'edit&id='.$thread.'&post='.$first);
		$I->seeElement(self::MARKED);

		$I->submitForm('#dataform', array(), 'update_thread');

		$I->assertSame(\Test\EditorCorpus::stored('font'), $this->stored($I, $first));
	}

	public function theEditFormOfAPostWhoseAuthorMayNotPostHtmlIsNotMarked(AcceptanceTester $I)
	{
		$gone = $this->haveGoneAuthorsPost($I);
		$I->loginToForum('tfkeeps');
		$this->seeUnmarked($I, $this->membersPost);
		$I->logoutFromForum();
		$I->loginAsAdmin();

		foreach(array($this->membersPost, $gone) as $post)
		{
			$this->seeUnmarked($I, $post);
		}
	}

	public function theEditorsListKeepsNothingOfAPostWhoseAuthorMayNotPostHtml(AcceptanceTester $I)
	{
		$gone = $this->haveGoneAuthorsPost($I);
		$I->loginToForum('tfkeeps');
		$members = $this->savedWithoutAndWithTheList($I, $this->membersPost);
		$I->logoutFromForum();
		$I->loginAsAdmin();
		$gones = $this->savedWithoutAndWithTheList($I, $gone);

		$I->assertSame($members['without the list'], $members['with the list'], 'the member\'s post, saved by the member');
		$I->assertSame($gones['without the list'], $gones['with the list'], 'the post of an author who is gone, saved by the administrator');

		foreach(array($this->membersPost, $gone) as $post)
		{
			$this->dontSeeListStoredIn($I, $post);
		}
	}

	public function anAdministratorsEditedPostIsFilteredAsBefore(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->amOnPage($this->editForm($this->adminsPost));

		$I->submitForm('#dataform', array('post' => \Test\EditorFixtures::FONT_EDITED), 'update_reply');

		$I->assertSame(\Test\EditorFixtures::FONT_EDITED_FILTERED, $this->stored($I, $this->adminsPost));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param \Codeception\Example $edit
	 * @example { "button": "update_reply" }
	 * @example { "button": "update_thread" }
	 */
	public function anEditedPostIsStoredAsBeforeWhereTheSiteHasItsOwnPostShortcodes(AcceptanceTester $I, \Codeception\Example $edit)
	{
		$thread = $I->haveForumThread('Fixture Thread Own', $this->ids['forumA'], 1);
		$first = $I->haveForumPost(\Test\EditorCorpus::stored('font'), $thread, $this->ids['forumA'], 1);
		$form = \Helper\ForumFixture::POST_FORM.'edit&id='.$thread.'&post='.$first;
		$I->writeAppFile(self::OWN_SHORTCODES, "<?php\nclass override_plugin_forum_post_shortcodes extends e_shortcode\n{\n\tpublic function sc_forum_post_breadcrumb()\n\t{\n\t\treturn 'k4w2 own shortcodes';\n\t}\n}\n");
		$I->haveSitePrefUntilAfter('sc_batch_override', 'forum_post_shortcodes');
		$I->loginAsAdmin();
		$I->amOnPage($form);
		$I->see('k4w2 own shortcodes');

		$this->post($I, $form, array('subject' => 'Fixture Thread Own', 'post' => \Test\EditorFixtures::FONT_EDITED, $edit['button'] => 'Update'));

		$I->assertSame(\Test\EditorFixtures::FONT_EDITED_FILTERED, $this->stored($I, $first));
	}

	public function aMembersEditedPostIsFilteredAsBefore(AcceptanceTester $I)
	{
		$I->loginToForum('tfkeeps');
		$I->amOnPage($this->editForm($this->membersPost));

		$I->submitForm('#dataform', array('post' => 'Look <details open ontoggle=x>y</details> here a+b, edited'), 'update_reply');

		$I->assertSame('Look y here a+b, edited', $this->stored($I, $this->membersPost));
	}

	public function aPostTheRequestListsAsUntouchedKeepsItsStoredTextAndTheListIsStoredNowhere(AcceptanceTester $I)
	{
		$I->loginAsAdmin();

		$this->post($I, $this->editForm($this->adminsPost), array('post' => 'Something else altogether', 'e-untouched' => array('post', 'k4w2-listed'), 'update_reply' => 'Update'));

		$I->assertSame(\Test\EditorCorpus::stored('font'), $this->stored($I, $this->adminsPost));
		$this->dontSeeListStoredIn($I, $this->adminsPost);
	}

	public function aListKeepsNothingWhereTheRequestIsNotThePostsEditForm(AcceptanceTester $I)
	{
		$I->loginAsAdmin();

		$this->post($I, \Helper\ForumFixture::POST_FORM.'quote&id='.$this->ids['threadA'].'&post='.$this->adminsPost, array('post' => 'Something else altogether', 'e-untouched' => array('post'), 'update_reply' => 'Update'));

		$I->assertSame('Something else altogether', $this->stored($I, $this->adminsPost));
	}

	public function aStoredZeroIsNeitherMarkedNorKeptAndItsUntouchedSaveStoresWhatItStoredBefore(AcceptanceTester $I)
	{
		$post = $I->haveForumPost('0', $this->ids['threadA'], $this->ids['forumA'], 1);
		$I->loginAsAdmin();
		$I->amOnPage($this->editForm($post));
		$I->seeElement('textarea[name=post]');
		$I->dontSeeElement('[data-keeps-untouched]');

		$I->submitForm('#dataform', array(), 'update_reply');

		$I->assertSame('0', $this->stored($I, $post));
	}

	public function onlyTheEditFormOfAStoredPostHasItsTextAreaMarked(AcceptanceTester $I)
	{
		$I->loginAsAdmin();

		$I->amOnPage($this->editForm($this->adminsPost));
		$I->seeElement(self::MARKED);

		foreach(array('quote&id='.$this->ids['threadA'].'&post='.$this->adminsPost, 'rp&id='.$this->ids['threadA'], 'nt&id='.$this->ids['forumA']) as $form)
		{
			$I->amOnPage(\Helper\ForumFixture::POST_FORM.$form);
			$I->seeElement('textarea[name=post]');
			$I->dontSeeElement('[data-keeps-untouched]');
		}

		$I->amOnPage('/e107_plugins/forum/forum_viewtopic.php?id='.$this->ids['threadA']);
		$I->seeElement('textarea');
		$I->dontSeeElement('[data-keeps-untouched]');

		$this->post($I, $this->editForm($this->adminsPost), array('post' => 'A text being previewed', 'fpreview' => 'Preview'));
		$I->seeInSource('>A text being previewed</textarea>');
		$I->dontSeeInSource('data-keeps-untouched');
	}

	/**
	 * @param AcceptanceTester $I
	 * @return int a reply in the thread whose author has no account
	 */
	private function haveGoneAuthorsPost(AcceptanceTester $I)
	{
		return $I->haveForumPost(self::GONE, $this->ids['threadA'], $this->ids['forumA'], 987654321);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $post
	 */
	private function seeUnmarked(AcceptanceTester $I, $post)
	{
		$I->amOnPage($this->editForm($post));
		$I->seeElement('textarea[name=post]');
		$I->dontSeeElement('[data-keeps-untouched]');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $post
	 * @return string[] what the post's edit form stores for {@see ForumPostEditorAreaCest::EDITED} posted without the editor's list and with it, the post put back as it was before each; fails where the first stores nothing new
	 */
	private function savedWithoutAndWithTheList(AcceptanceTester $I, $post)
	{
		$was = $this->stored($I, $post);
		$saved = array();

		foreach(array('without the list' => array(), 'with the list' => array('e-untouched' => array('post', 'k4w2-listed'))) as $how => $list)
		{
			$I->updateInDatabase('e107_forum_post', array('post_entry' => $was), array('post_id' => $post));
			$this->post($I, $this->editForm($post), array('post' => self::EDITED, 'update_reply' => 'Update') + $list);
			$saved[$how] = $this->stored($I, $post);
		}

		$I->assertNotSame($was, $saved['without the list'], 'precondition: the edit is stored');

		return $saved;
	}

	/**
	 * @param int $post
	 * @return string the address of the post's edit form
	 */
	private function editForm($post)
	{
		return \Helper\ForumFixture::POST_FORM.'edit&id='.$this->ids['threadA'].'&post='.$post;
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $post
	 * @return string the post's text as stored
	 */
	private function stored(AcceptanceTester $I, $post)
	{
		return $I->grabFromDatabase('e107_forum_post', 'post_entry', array('post_id' => $post));
	}

	/**
	 * Fails where the post's text or its attachments hold the name the editor's list sent.
	 *
	 * @param AcceptanceTester $I
	 * @param int $post
	 */
	private function dontSeeListStoredIn(AcceptanceTester $I, $post)
	{
		$I->dontSeeInDatabase('e107_forum_post', array('post_id' => $post, 'post_entry like' => '%k4w2-listed%'));
		$I->dontSeeInDatabase('e107_forum_post', array('post_id' => $post, 'post_attachments like' => '%k4w2-listed%'));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $url
	 * @param array $fields what to post there, the page's token added
	 */
	private function post(AcceptanceTester $I, $url, array $fields)
	{
		$I->sendPostRequest($url, $fields + array('e-token' => $I->grabForumToken($url)));
	}
}
