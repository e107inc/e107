<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * @group plugins
 *
 * Covers the optional per-section 'caption' key of $FAQS_TEMPLATE, resolved by
 * {@see faqs_shortcodes::caption()} for issue #5983, and the parameter shapes
 * {@see faqs_shortcodes::sc_faq_question()} is handed by the shipped templates,
 * for issue #6376, and the ask-a-question form with its pref never saved, for
 * issue #6424.
 */
class faqs_shortcodesTest extends \Test\Unit
{
	/** @var faqs_shortcodes */
	protected $sc;

	/** @var string */
	protected $faqQuestion = 'Which "theme" do you prefer & why?';

	protected function _before()
	{
		require_once(e_PLUGIN . 'faqs/faqs_shortcodes.php');

		$this->sc = new faqs_shortcodes();
		$this->sc->setVars(array(
			'faq_id'        => 42,
			'faq_question'  => $this->faqQuestion,
			'faq_answer'    => 'Whichever one you can still edit in five years.',
			'faq_tags'      => '',
			'faq_datestamp' => 0,
		));
	}

	public function testATemplateWithoutACaptionKeepsTheConstant()
	{
		$this->assertSame('FAQ Search', $this->sc->caption(array(), 'search', 'FAQ Search'));
		$this->assertSame('FAQ Search', $this->sc->caption(array('search' => array()), 'search', 'FAQ Search'));
		$this->assertSame('FAQ', $this->sc->caption(array('add' => array('start' => '<div>')), 'add', 'FAQ'));
	}

	/**
	 * The top-level $FAQS_TEMPLATE['caption'] belongs to the listing page and
	 * must not leak into a section that defines none of its own.
	 */
	public function testTheListingCaptionIsNotReadBySections()
	{
		$tmpl = array('caption' => '{FAQ_CAPTION}');

		$this->assertSame('FAQ Search', $this->sc->caption($tmpl, 'search', 'FAQ Search'));
		$this->assertSame('FAQ', $this->sc->caption($tmpl, 'add', 'FAQ'));
	}

	/**
	 * The reason the key is read with isset() rather than a truthy check: an
	 * empty caption is the only way to ask for the wrapper without a heading.
	 */
	public function testAnEmptyCaptionIsHonouredRatherThanFallingBack()
	{
		$tmpl = array('search' => array('caption' => ''));

		$this->assertSame('', $this->sc->caption($tmpl, 'search', 'FAQ Search'));
	}

	public function testAPlainCaptionIsPassedThrough()
	{
		$tmpl = array('search' => array('caption' => 'Search the answers'));

		$this->assertSame('Search the answers', $this->sc->caption($tmpl, 'search', 'FAQ Search'));
	}

	/**
	 * The caption reaches the same shortcode surface as the neighbouring keys,
	 * which is what lets a template move a heading into the wrapper.
	 */
	public function testACaptionResolvesTheSameShortcodesAsTheBatch()
	{
		$markup = '{FAQ_CAPTION} <small>{SITENAME}</small>';
		$tmpl = array('add' => array('caption' => $markup));

		$this->assertSame(
			e107::getParser()->parseTemplate($markup, true, $this->sc),
			$this->sc->caption($tmpl, 'add', 'FAQ')
		);
	}

	/**
	 * A caption resolves against the row the batch already holds, which is what
	 * lets a section heading carry item shortcodes.
	 */
	public function testACaptionResolvesTheFaqTheBatchHolds()
	{
		$tmpl = array('add' => array('caption' => '{FAQ_QUESTION}'));

		$this->assertSame(
			e107::getParser()->toHTML($this->faqQuestion, true, 'TITLE'),
			$this->sc->caption($tmpl, 'add', 'FAQ')
		);
	}

	/**
	 * BC control: neither key is defined by any shipped template, so every
	 * existing site still renders the caption it renders today.
	 *
	 * Read as source rather than included. {@see e107::getTemplate()} fills its
	 * registry through include_once(), so including a template file here would
	 * leave the loader holding an empty template set for the rest of the process
	 * and break whichever test next rendered an FAQ.
	 */
	public function testNoShippedFaqsTemplateDefinesASectionCaption()
	{
		$file = e_PLUGIN . 'faqs/templates/faqs_template.php';

		$this->assertFileExists($file);

		$source = file_get_contents($file);
		$assignment = '/^\s*\$FAQS_TEMPLATE\[\'%s\'\]\[\'%s\'\]/m';

		$this->assertGreaterThan(
			0,
			preg_match_all(sprintf($assignment, 'all', 'start'), $source),
			$file . ': the scan matched no section key, so it would not match a caption either'
		);

		foreach(array('search', 'add') as $section)
		{
			$this->assertSame(
				0,
				preg_match_all(sprintf($assignment, $section, 'caption'), $source),
				$file . ' defines a ' . $section . ' caption, so this change is no longer a no-op'
			);
		}
	}

	public function testAQuestionWithNoParametersIsParsedAsATitle()
	{
		$this->assertSame(
			e107::getParser()->toHTML($this->faqQuestion, true, 'TITLE'),
			$this->sc->sc_faq_question()
		);
	}

	/**
	 * The colon form arrives already parsed, so the pipe form's two sets are
	 * absent rather than empty and reading them warns on every render.
	 */
	public function testTheColonFormAsTheSchemaTemplateWritesIt()
	{
		$this->assertSame(
			e107::getParser()->toText($this->faqQuestion),
			$this->sc->sc_faq_question(array('html' => 0))
		);
	}

	public function testThePipeFormStillReachesTheSecondSet()
	{
		$this->assertSame(
			e107::getParser()->toHTML($this->faqQuestion, true, 'TITLE'),
			$this->sc->sc_faq_question('|tags=1')
		);
	}

	public function testAQuestionCannotAddParametersToTheShareButtons()
	{
		$this->sc->setVars(array(
			'faq_id'       => 42,
			'faq_question' => 'Why x&class=x%22%3E%3Csvg%20onload%3Dalert(1)%3E y',
			'faq_tags'     => '',
		));

		$html = $this->sc->sc_faq_share();

		$this->assertStringContainsString('social-share', $html, 'The share buttons did not render, so the row proves nothing');
		$this->assertStringNotContainsString('<svg', $html, 'A question added a parameter to the share buttons: '.$html);
	}

	public function testWithTheAskingClassNeverSavedNoQuestionFormIsShown()
	{
		$config = e107::getPlugConfig('faqs');
		$saved = $config->get('submit_question');
		$config->remove('submit_question');

		try
		{
			$this->assertEmpty($this->sc->sc_faq_submit_question(array('expand' => 1)));
		}
		finally
		{
			if($saved !== null)
			{
				$config->set('submit_question', $saved);
			}
		}
	}

	public function testTheSchemaTemplateGetsAnAnswerAsPlainText()
	{
		$this->sc->addVars(array('faq_answer' => '<p>One &amp; <b>two</b><br />three</p>'));

		self::assertStringContainsString('<b>two</b>', $this->sc->sc_faq_answer());

		$this->sc->setScVar('answerAsText', true);

		self::assertSame("One &amp; two\nthree", $this->sc->sc_faq_answer());
	}
}
