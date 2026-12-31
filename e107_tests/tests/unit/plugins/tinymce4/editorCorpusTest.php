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
 * tests/_data/editor/corpus.php flags a fixture todb_identity exactly when {@see e_parse::toDB()} gives it back byte for byte from what an admin edit form that shows it posts untouched, with no editor in the way.
 */
class editorCorpusTest extends \Test\Unit
{
	use \Test\EditorAreas;

	/**
	 * @return array every fixture but those that carry an image
	 */
	public function fixtures()
	{
		return \Test\EditorCorpus::cases(function ($fixture)
		{
			return !$fixture['image'];
		});
	}

	/**
	 * @dataProvider fixtures
	 * @param string $name
	 */
	public function testToDbGivesAnUntouchedPostOfAFixtureBackExactlyWhenItIsFlagged($name)
	{
		$corpus = \Test\EditorCorpus::fixtures();
		$fixture = $corpus[$name];
		$filtered = $this->filtered($fixture);

		if($fixture['todb_identity'])
		{
			$this->assertSame($fixture['stored'], $filtered);
		}
		else
		{
			$this->assertNotSame($fixture['stored'], $filtered);
		}
	}

	/**
	 * @param array $fixture
	 * @return string what {@see e_parse::toDB()}, called as the admin model calls it for the fixture's author, makes of the admin edit form posted untouched
	 */
	private function filtered(array $fixture)
	{
		$script = isset($fixture['needs']['prefs']['post_script']) ? e_UC_PUBLIC : e_UC_NOBODY;
		$form = $this->untouchedSubmission('<form>'.$this->editorArea($fixture['stored']).'</form>', 'news_body');
		$this->assertArrayHasKey('news_body', (array) $form, 'the form draws the editor area');

		return $this->withPostClasses(e_UC_PUBLIC, $script, function () use ($form)
		{
			return e107::getParser()->toDB($form['news_body'], false, false, 'model', array('type' => 'bbarea', 'field' => 'news_body'));
		});
	}

	/**
	 * @param string $stored
	 * @return string the editor area the admin edit form draws for the stored value with no editor, the first editor area on its page
	 */
	private function editorArea($stored)
	{
		$restorePrefs = $this->withCorePrefs(array('wysiwyg' => false));
		$restoreEditor = self::editorOff();

		try
		{
			return e107::getForm()->renderElement('news_body', e107::getForm()->plainTextValue($stored, true), array('type' => 'bbarea'));
		}
		finally
		{
			$restoreEditor();
			$restorePrefs();
		}
	}
}
