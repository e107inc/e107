<?php

class e_formEditorAreaTest extends \Test\Unit
{
	use \Test\EditorAreas;

	const WRAPPER = "<div class='bbarea large input-block-level'>\n\t\t<div class='field-spacer'><!-- --></div>\n";

	/**
	 * @return array[] the wysiwyg option of the call, whether the viewer may post HTML, whether the bbcode buttons are drawn
	 */
	public function viewers()
	{
		return array(
			'no editor' => array(false, true, true),
			'the editor, for a viewer who may post HTML' => array(true, true, false),
			'the editor, for a viewer who may not' => array(true, false, true),
		);
	}

	/**
	 * @dataProvider viewers
	 * @param bool $editor
	 * @param bool $mayPostHtml
	 * @param bool $buttons
	 */
	public function testAnEditorAreaHasItsBbcodeButtonsUnlessTheEditorIsOnForAViewerWhoMayPostHtml($editor, $mayPostHtml, $buttons)
	{
		$html = $this->withEditorPreference(function () use ($editor, $mayPostHtml)
		{
			return $this->withPostClasses($mayPostHtml ? e_UC_PUBLIC : e_UC_NOBODY, e_UC_NOBODY, function () use ($editor)
			{
				return e107::getForm()->bbarea('k4w2_body', 'text', '', '_common', 'large', array('wysiwyg' => $editor));
			});
		});

		$beforeTheBox = (string) substr($html, 0, strpos($html, '<textarea'));

		$this->assertStringStartsWith(self::WRAPPER, $beforeTheBox);
		$this->assertSame($buttons, $beforeTheBox !== self::WRAPPER);
	}

	/**
	 * @return array[] one fixture name of tests/_data/editor/corpus.php each
	 */
	public function fixtures()
	{
		return \Test\EditorCorpus::cases();
	}

	/**
	 * @dataProvider fixtures
	 * @param string $name
	 */
	public function testAnEditorAreaPostedBackAsItsFormShowedItIsUntouched($name)
	{
		$corpus = \Test\EditorCorpus::fixtures();
		$stored = $corpus[$name]['stored'];

		$untouched = $this->withEditorPreference(function () use ($stored)
		{
			$draw = function () use ($stored)
			{
				return e107::getForm()->renderElement('k4w2_body', e107::getForm()->plainTextValue($stored, true), array('type' => 'bbarea'));
			};
			$form = $this->untouchedSubmission('<form>'.$draw().'</form>', 'k4w2_body');
			e107::wysiwyg(false);

			return e107::getForm()->untouchedEditorAreas($form, array('k4w2_body' => $stored), $draw);
		});

		$this->assertSame(array('k4w2_body' => $stored), $untouched);
	}

	public function testOnlyAnEditorAreaThatWasDrawnPostedAndStoredCanBeUntouched()
	{
		$stored = array('k4w2_same' => 'one', 'k4w2_changed' => 'two', 'k4w2_joined' => "one\ntwo", 'k4w2_empty' => '', 'k4w2_array' => array('three'), 'k4w2_undrawn' => 'four', 'k4w2_unposted' => 'five');
		$posted = array('k4w2_same' => 'one', 'k4w2_changed' => 'two!', 'k4w2_joined' => 'onetwo', 'k4w2_empty' => '', 'k4w2_array' => 'three', 'k4w2_undrawn' => 'four', 'k4w2_unstored' => 'six');

		$untouched = $this->withEditorPreference(function () use ($posted, $stored)
		{
			return e107::getForm()->untouchedEditorAreas($posted, $stored, function ()
			{
				$form = e107::getForm();
				$form->bbarea('k4w2_same', 'one');
				$form->bbarea('k4w2_changed', 'two');
				$form->bbarea('k4w2_joined', "one\ntwo");
				$form->bbarea('k4w2_empty', '');
				$form->bbarea('k4w2_array', 'three');
				$form->bbarea('k4w2_unposted', 'five');
				$form->bbarea('k4w2_unstored', 'six');
				$form->textarea('k4w2_undrawn', 'four');
			});
		});

		$this->assertSame(array('k4w2_same' => 'one'), $untouched);
	}

	/**
	 * @return array[] a stored text PHP calls empty, then whether the request lists its editor area under e-untouched
	 */
	public function textsPhpCallsEmpty()
	{
		return array(
			'an empty text posted back as shown' => array('', false),
			'an empty text listed' => array('', true),
			'0 posted back as shown' => array('0', false),
			'0 listed' => array('0', true),
		);
	}

	/**
	 * @dataProvider textsPhpCallsEmpty
	 * @param string $stored
	 * @param bool   $listed
	 */
	public function testAStoredTextPhpCallsEmptyIsNeverUntouched($stored, $listed)
	{
		$untouched = $this->withRequestListing($listed ? array('k4w2_body') : null, function () use ($stored)
		{
			return e107::getForm()->untouchedEditorAreas(array('k4w2_body' => $stored), array('k4w2_body' => $stored), function () use ($stored)
			{
				e107::getForm()->bbarea('k4w2_body', $stored);
			});
		});

		$this->assertSame(array(), $untouched);
	}

	/**
	 * @return array[] what the request holds under e-untouched, or null for nothing, then the names kept besides the one that compares as untouched
	 */
	public function listings()
	{
		return array(
			'nothing' => array(null, array()),
			'an area that was changed' => array(array('k4w2_changed'), array('k4w2_changed')),
			'an area the form does not draw' => array(array('k4w2_undrawn'), array('k4w2_undrawn')),
			'several areas' => array(array('k4w2_undrawn', 'k4w2_same', 'k4w2_changed'), array('k4w2_changed', 'k4w2_undrawn')),
			'an area whose stored text is empty' => array(array('k4w2_empty'), array()),
			'an area whose stored value is no text' => array(array('k4w2_array'), array()),
			'an area that was not posted' => array(array('k4w2_unposted'), array()),
			'an area the save holds no stored text for' => array(array('k4w2_unstored'), array()),
			'the start or the end of a name' => array(array('k4w2_change', 'w2_changed', 'k4w2_changed ', ' k4w2_changed'), array()),
			'a name in another case' => array(array('K4W2_CHANGED'), array()),
			'one language of a field by its full name' => array(array('k4w2_notes[English]'), array('k4w2_notes[English]')),
			'one language of a field by the field alone' => array(array('k4w2_notes'), array()),
			'a single text by the name of a language of it' => array(array('k4w2_changed[English]'), array()),
			'a text instead of a list' => array('k4w2_changed', array()),
			'a list of lists' => array(array(array('k4w2_changed'), 'k4w2_notes' => array('English' => 'k4w2_notes[English]')), array()),
			'values that are no texts' => array(array(7, 7.0, true, null), array()),
			'a number as a text' => array(array('7'), array(7)),
		);
	}

	/**
	 * @dataProvider listings
	 * @param mixed    $listed
	 * @param string[] $kept
	 */
	public function testAnEditorAreaTheRequestListsAsUntouchedKeepsItsStoredTextWhateverWasPosted($listed, array $kept)
	{
		$stored = array('k4w2_same' => 'one', 'k4w2_changed' => 'two', 'k4w2_empty' => '', 'k4w2_array' => array('three'), 'k4w2_undrawn' => 'four', 'k4w2_unposted' => 'five', 'k4w2_notes[English]' => 'seven', 7 => 'eight');
		$posted = array('k4w2_same' => 'one', 'k4w2_changed' => 'two!', 'k4w2_empty' => 'new', 'k4w2_array' => 'three', 'k4w2_undrawn' => 'four!', 'k4w2_unstored' => 'six', 'k4w2_notes[English]' => 'seven!', 7 => 'eight!');

		$untouched = $this->withRequestListing($listed, function () use ($posted, $stored)
		{
			return e107::getForm()->untouchedEditorAreas($posted, $stored, function ()
			{
				$form = e107::getForm();
				$form->bbarea('k4w2_same', 'one');
				$form->bbarea('k4w2_changed', 'two');
				$form->bbarea('k4w2_empty', '');
				$form->bbarea('k4w2_array', 'three');
				$form->bbarea('k4w2_unposted', 'five');
				$form->bbarea('k4w2_unstored', 'six');
			});
		});
		$expected = array_intersect_key($stored, array_flip(array_merge($kept, array('k4w2_same'))));
		ksort($expected);
		ksort($untouched);

		$this->assertSame($expected, $untouched);
	}

	public function testEditorAreasAreNotDrawnAgainWhenTheRequestListsEveryOneOfThemAsUntouched()
	{
		$draws = 0;

		$untouched = $this->withRequestListing(array('k4w2_body', 'k4w2_intro'), function () use (&$draws)
		{
			return e107::getForm()->untouchedEditorAreas(array('k4w2_body' => 'a', 'k4w2_intro' => 'b', 'k4w2_empty' => 'c'), array('k4w2_body' => 'one', 'k4w2_intro' => 'two', 'k4w2_empty' => ''), function () use (&$draws)
			{
				$draws++;
			});
		});

		$this->assertSame(array('k4w2_body' => 'one', 'k4w2_intro' => 'two'), $untouched);
		$this->assertSame(0, $draws);
	}

	/**
	 * @return array[] what the request holds under e-untouched
	 */
	public function parameters()
	{
		return array(
			'a list that names the area' => array(array('k4w2_body')),
			'a list that names another' => array(array('k4w2_other')),
			'an empty list' => array(array()),
			'a text' => array('k4w2_body'),
			'an empty text' => array(''),
		);
	}

	/**
	 * @dataProvider parameters
	 * @param mixed $listed
	 */
	public function testTheListOfUntouchedAreasLeavesThePostTheFirstTimeItIsReadAndCountsUntilTheRequestEnds($listed)
	{
		$kept = $listed === array('k4w2_body') ? array('k4w2_body' => 'stored') : array();

		$asked = $this->withRequestListing($listed, function () use ($kept)
		{
			$_POST['k4w2_body'] = 'posted';
			$step = function (array $posted, array $stored)
			{
				return e107::getForm()->untouchedEditorAreas($posted, $stored, function ()
				{
				});
			};

			return array(
				'a save that hands nothing in' => array($step(array(), array()), $_POST),
				'the first save' => array($step(array('k4w2_body' => 'posted'), array('k4w2_body' => 'stored')), $_POST),
				'the next save' => array($step(array('k4w2_body' => 'posted'), array('k4w2_body' => 'stored')), $_POST),
			);
		});

		$this->assertSame(array(
			'a save that hands nothing in' => array(array(), array('k4w2_body' => 'posted')),
			'the first save' => array($kept, array('k4w2_body' => 'posted')),
			'the next save' => array($kept, array('k4w2_body' => 'posted')),
		), $asked);
	}

	public function testAListOfUntouchedAreasIsNotRememberedForARequestThatBringsAnother()
	{
		$step = function ()
		{
			return e107::getForm()->untouchedEditorAreas(array('k4w2_body' => 'posted'), array('k4w2_body' => 'stored'), function ()
			{
			});
		};

		$asked = $this->withRequestListing(array('k4w2_body'), function () use ($step)
		{
			$first = $step();
			$_POST['e-untouched'] = array('k4w2_other');

			return array($first, $step());
		});

		$this->assertSame(array(array('k4w2_body' => 'stored'), array()), $asked);
	}

	/**
	 * @return array[] what an editor area hands its text area, then the text a browser shows for it, or null where PHP cannot tell
	 */
	public function contents()
	{
		return array(
			'plain text' => array('plain text', 'plain text'),
			'an encoded ampersand' => array('Fish &amp; chips', 'Fish & chips'),
			'an ampersand before a space' => array('Fish & chips', 'Fish & chips'),
			'an ampersand before a digit or a semicolon' => array('R&1; A&; B&', 'R&1; A&; B&'),
			'named references' => array('caf&eacute; &copy; 2026 &hellip; &check;', "caf\xC3\xA9 \xC2\xA9 2026 \xE2\x80\xA6 \xE2\x9C\x93"),
			'encoded markup and quotes' => array('&lt;b&gt; &quot;x&quot; &#039;y&#039; &apos;z&apos;', '<b> "x" \'y\' \'z\''),
			'numeric references' => array('&#8364; &#x20AC; &#X41; a&#10;b', "\xE2\x82\xAC \xE2\x82\xAC A a\nb"),
			'a reference encoded twice' => array('&amp;lt; &amp;copy', '&lt; &copy'),
			'markup characters as they are' => array('a < b > c', 'a < b > c'),
			'stored HTML as it is' => array('[html]<p class="x">caf&eacute;</p>[/html]', "[html]<p class=\"x\">caf\xC3\xA9</p>[/html]"),
			'line breaks that open the text' => array("\n\nline\r\nline", "\nline\nline"),
			'a NUL' => array("a\0b", "a\xEF\xBF\xBDb"),
			'percent sequences' => array('rate 100%, q=a%20b%2Fc %3Cb%3E %27', 'rate 100%, q=a%20b%2Fc %3Cb%3E %27'),
			'an ampersand before a letter' => array('AT&T', null),
			'a named reference without its semicolon' => array('&copy 2026', null),
			'a name that only starts with a reference' => array('&ampx;', null),
			'a numeric reference without its semicolon' => array('&#65 b', null),
			'a numeric reference to a C1 control' => array('a &#128; b', null),
			'a hexadecimal reference to a C1 control' => array('a &#x99; b', null),
			'a numeric reference to nothing' => array('a &#0; b &#; c', null),
			'a numeric reference to a carriage return' => array('a&#13;b', null),
			'the end of a text area' => array('a </textarea> b', null),
			'the end of a text area in another case' => array('a </TextArea b', null),
			'bytes that are not UTF-8' => array("[html]<p>caf\xE9</p>[/html]", null),
			'a number' => array(5, null),
		);
	}

	/**
	 * @dataProvider contents
	 * @param mixed       $content
	 * @param string|null $shown
	 */
	public function testAnEditorAreaIsUntouchedOnlyWhereItsContentReadsTheSameInABrowser($content, $shown)
	{
		$decoded = html_entity_decode((string) $content, ENT_QUOTES | ENT_HTML5, 'UTF-8');

		foreach(($shown === null) ? array($decoded, '') : array($shown) as $posted)
		{
			$untouched = $this->withEditorPreference(function () use ($content, $posted)
			{
				return e107::getForm()->untouchedEditorAreas(array('k4w2_body' => str_replace("\n", "\r\n", $posted)), array('k4w2_body' => 'stored'), function () use ($content)
				{
					e107::getForm()->bbarea('k4w2_body', $content, '', '_common', 'large', array('wysiwyg' => false));
				});
			});

			$this->assertSame(($shown === null) ? array() : array('k4w2_body' => 'stored'), $untouched);
		}
	}

	/**
	 * @return array[] the options of the call, then whether the text area is marked
	 */
	public function marks()
	{
		return array(
			'no option' => array(array(), false),
			'no stored text' => array(array('keepsUntouched' => null), false),
			'true' => array(array('keepsUntouched' => true), false),
			'false' => array(array('keepsUntouched' => false), false),
			'an empty stored text' => array(array('keepsUntouched' => ''), false),
			'a stored 0' => array(array('keepsUntouched' => '0'), false),
			'a stored value that is no text' => array(array('keepsUntouched' => array('Fish &amp; chips')), false),
			'a stored text' => array(array('keepsUntouched' => 'Fish &amp; chips'), true),
			'a stored text, as a query string' => array('keepsUntouched=Fish', true),
		);
	}

	/**
	 * @dataProvider marks
	 * @param array|string $options
	 * @param bool         $marked
	 */
	public function testAnEditorAreaIsMarkedOnlyWhereItsCallerHandsItAStoredTextASaveMayKeep($options, $marked)
	{
		$html = $this->withEditorPreference(function () use ($options)
		{
			return e107::getForm()->bbarea('k4w2_body', 'Fish &amp; chips', '', '_common', 'large', $options);
		});

		$this->assertSame(1, preg_match('#<textarea[^>]*>[^<]*</textarea>#', $html, $box));
		$this->assertSame("<textarea name='k4w2_body' rows='20' cols='70' id='k4w2-body' class='tbox bbarea  large input-block-level e-wysiwyg e-autoheight form-control e-autoheight'  ".($marked ? " data-keeps-untouched='1'" : '').'>Fish &amp; chips</textarea>', $box[0]);
		$this->assertSame($marked ? 1 : 0, substr_count($html, 'keeps'));
	}

	/**
	 * @dataProvider contents
	 * @param mixed       $content
	 * @param string|null $shown
	 */
	public function testAnEditorAreaIsMarkedOnlyWhereItsContentReadsTheSameInABrowser($content, $shown)
	{
		$html = $this->withEditorPreference(function () use ($content)
		{
			return e107::getForm()->bbarea('k4w2_body', $content, '', '_common', 'large', array('keepsUntouched' => 'stored', 'wysiwyg' => false));
		});

		$this->assertSame(($shown === null) ? 0 : 1, substr_count($html, " data-keeps-untouched='1'"));
	}

	/**
	 * @dataProvider contents
	 * @param mixed $content
	 */
	public function testAnyTextTheRichTextEditorShowsIsMarkedAndUntouchedAsItIsPostedBack($content)
	{
		$shown = null;
		$untouched = $this->withEditorPreference(function () use ($content, &$shown)
		{
			$draw = function () use ($content)
			{
				return e107::getForm()->bbarea('k4w2_body', $content, '', '_common', 'large', array('keepsUntouched' => 'stored'));
			};
			$shown = $draw();

			return e107::getForm()->untouchedEditorAreas($this->untouchedForm('<form>'.$shown.'</form>', 'k4w2_body'), array('k4w2_body' => 'stored'), $draw);
		});

		$this->assertSame(is_string($content) ? array('k4w2_body' => 'stored') : array(), $untouched);
		$this->assertSame(is_string($content) ? 1 : 0, substr_count($shown, " data-keeps-untouched='1'"));
	}

	public function testAMarkedEditorAreaNamesWhatOnlyAChangedTextLoses()
	{
		$boxes = $this->withEditorPreference(function ()
		{
			return $this->withPostClasses(e_UC_PUBLIC, e_UC_PUBLIC, function ()
			{
				$text = '[html]<p onclick="'.uniqid('a').'()">one</p>[/html]';
				$form = e107::getForm();

				return array($form->bbarea('k4w2_body', $text), $form->bbarea('k4w2_body', $text, '', '_common', 'large', array('keepsUntouched' => $text)));
			});
		});

		$this->assertStringContainsString('If you save, this will be left out: onclick.', $boxes[0]);
		$this->assertStringContainsString('If you change this text and save it, this will be left out: onclick.', $boxes[1]);
	}

	public function testAFieldDeclarationCannotMarkTheEditorAreaTheElementRendererDraws()
	{
		$marks = $this->withEditorPreference(function ()
		{
			$form = e107::getForm();

			return array(
				substr_count($form->renderElement('k4w2_body', 'text', array('type' => 'bbarea')), 'data-keeps-untouched'),
				substr_count($form->renderElement('k4w2_body', 'text', array('type' => 'bbarea', 'keepsUntouched' => true)), 'data-keeps-untouched'),
				substr_count($form->renderElement('k4w2_body', 'text', array('type' => 'bbarea', 'keepsUntouched' => 'text')), 'data-keeps-untouched'),
				substr_count($form->renderElement('k4w2_body', 'text', array('type' => 'textarea', 'keepsUntouched' => true)), 'data-keeps-untouched'),
			);
		});

		$this->assertSame(array(0, 0, 0, 0), $marks);
	}

	public function testAStepAskedWhileAnotherStepsDrawRunsLeavesTheOtherHearingItsAreas()
	{
		$inner = null;
		$outer = $this->withEditorPreference(function () use (&$inner)
		{
			$form = e107::getForm();

			return $form->untouchedEditorAreas(array('k4w2_body' => 'body', 'k4w2_intro' => 'intro'), array('k4w2_body' => 'stored body', 'k4w2_intro' => 'stored intro'), function () use ($form, &$inner)
			{
				$form->bbarea('k4w2_body', 'body');
				$inner = $form->untouchedEditorAreas(array('k4w2_note' => 'note'), array('k4w2_note' => 'stored note'), function () use ($form)
				{
					$form->bbarea('k4w2_note', 'note');
				});
				$form->bbarea('k4w2_intro', 'intro');
			});
		});

		$this->assertSame(array('k4w2_note' => 'stored note'), $inner);
		$this->assertSame(array('k4w2_body' => 'stored body', 'k4w2_intro' => 'stored intro'), $outer);
	}

	public function testFindingTheUntouchedEditorAreasLeavesTheRequestAsItWas()
	{
		$plain = $this->drawnTwice(function ()
		{
		});
		$after = $this->drawnTwice(function (callable $draw)
		{
			$_SESSION['media_category'] = 'k4w2_before';
			$editor = e107::wysiwyg(null, true);

			$this->assertSame(array('k4w2_body' => 'stored'), e107::getForm()->untouchedEditorAreas(array('k4w2_body' => 'text'), array('k4w2_body' => 'stored'), $draw));
			$this->assertSame('k4w2_before', $_SESSION['media_category']);
			$this->assertSame($editor, e107::wysiwyg(null, true));
		});
		$afterAFailure = $this->drawnTwice(function (callable $draw)
		{
			$editor = e107::wysiwyg(null, true);

			try
			{
				e107::getForm()->untouchedEditorAreas(array('k4w2_body' => 'text'), array('k4w2_body' => 'stored'), function () use ($draw)
				{
					$draw();

					throw new RuntimeException('k4w2');
				});
				$this->fail('the draw did not throw');
			}
			catch(RuntimeException $e)
			{
				$this->assertSame('k4w2', $e->getMessage());
			}

			$this->assertSame($editor, e107::wysiwyg(null, true));
		});

		$this->assertStringContainsString('>text</textarea>', $plain[0]);
		$this->assertSame($plain, $after);
		$this->assertSame($plain, $afterAFailure);
	}

	/**
	 * @param callable $before run before each draw, given the draw
	 * @return string[] an editor area drawn twice by one new form object, from the state a request starts in
	 */
	private function drawnTwice(callable $before)
	{
		return $this->withEditorPreference(function () use ($before)
		{
			$form = new e_form(true);
			$draw = function () use ($form)
			{
				return $form->bbarea('k4w2_body', 'text');
			};
			$drawn = array();

			foreach(array(0, 1) as $time)
			{
				$before($draw);
				$drawn[$time] = $draw();
			}

			return $drawn;
		});
	}
}
