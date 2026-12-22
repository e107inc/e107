<?php

/**
 * A model that was told which of its fields a form shows in an editor area keeps the stored text of an area posted back untouched, one language at a time where the field holds a text per language.
 */
class e_front_modelEditorAreaTest extends \Test\Unit
{
	use \Test\EditorAreas;

	/** @var int how often the draw of {@see e_front_modelEditorAreaTest::model()} ran */
	private $draws;

	/** @var callable the draw of the last {@see e_front_modelEditorAreaTest::model()} */
	private $draw;

	/** @var callable puts the preferences and the editor back */
	private $restore;

	protected function _before()
	{
		$this->restore = $this->editorPreferenceOn();
		$this->draws = 0;
	}

	protected function _after()
	{
		call_user_func($this->restore);
	}

	/**
	 * @return array[] the model's data, its data types, the path asked, whether a text is posted for the field, whether the save keeps an untouched stored text there, which the form and the step then hold to being a text to keep
	 */
	public function paths()
	{
		$record = array('m7x_id' => 5, 'body' => \Test\EditorCorpus::stored('font'), 'empty' => '', 'other' => \Test\EditorCorpus::stored('font'), 'notes' => array('English' => \Test\EditorCorpus::stored('font'), 'French' => ''));
		$types = array('body' => 'str', 'empty' => 'str', 'other' => 'str', 'notes' => 'str');

		return array(
			'a stored text' => array($record, $types, 'body', false, true),
			'a stored text while one is posted' => array($record, $types, 'body', true, false),
			'an empty text' => array($record, $types, 'empty', false, true),
			'a field no editor area was named for' => array($record, $types, 'other', false, false),
			'a record that does not exist yet' => array(array('m7x_id' => 0) + $record, $types, 'body', false, false),
			'one language of a field' => array($record, $types, 'notes/English', false, true),
			'one language while one is posted' => array($record, $types, 'notes/English', true, false),
			'an empty language' => array($record, $types, 'notes/French', false, true),
			'a language that is not stored' => array($record, $types, 'notes/German', false, true),
			'a field of languages as a whole' => array($record, $types, 'notes', false, true),
			'a language of a field that stores one text' => array($record, $types, 'body/English', false, true),
			'a language of a field the filter writes as one string' => array($record, array('notes' => 'json') + $types, 'notes/English', false, false),
		);
	}

	/**
	 * @dataProvider paths
	 * @param array  $data
	 * @param array  $types
	 * @param string $path
	 * @param bool   $posted
	 * @param bool   $keeps
	 */
	public function testAnUntouchedTextIsKeptOnlyForANamedFieldOfAStoredRecordWithNothingPostedForIt(array $data, array $types, $path, $posted, $keeps)
	{
		$model = $this->model($data, $types);

		if($posted)
		{
			$model->setPostedData(strstr($path.'/', '/', true), 'posted');
		}

		$this->assertSame($keeps, $model->keepsUntouched($path));
	}

	public function testAModelWithoutAnIdFieldKeepsAnUntouchedText()
	{
		$model = new e_front_model(array('body' => \Test\EditorCorpus::stored('font')));
		$model->setDataFields(array('body' => 'str'))->setEditorArea('body', function ()
		{
		});

		$this->assertTrue($model->keepsUntouched('body'));
	}

	/**
	 * @return array[] a stored body, then whether the viewer may post HTML: every fixture of tests/_data/editor/corpus.php, and a body whose markup is stored encoded
	 */
	public function storedBodies()
	{
		$bodies = array_map(function ($fixture)
		{
			return $fixture['stored'];
		}, \Test\EditorCorpus::fixtures());
		$bodies['markup stored encoded'] = \Test\EditorFixtures::ENCODED;
		$cases = array();

		foreach($bodies as $name => $stored)
		{
			$cases[$name.', shown to a viewer who may post HTML'] = array($stored, true);
			$cases[$name.', shown to a viewer who may not'] = array($stored, false);
		}

		return $cases;
	}

	/**
	 * @dataProvider storedBodies
	 * @param string $stored
	 * @param bool   $mayPostHtml
	 */
	public function testAStoredBodyIsMarkedAndKeptWhenTheAdminFormThatShowsItIsPostedBackUntouched($stored, $mayPostHtml)
	{
		$saved = $this->withPostClasses($mayPostHtml ? e_UC_PUBLIC : e_UC_NOBODY, e_UC_NOBODY, function () use ($stored)
		{
			$model = $this->plainModel(array('m7x_id' => 5, 'body' => $stored), array('body' => 'str'));
			$draw = function () use ($model)
			{
				return e107::getForm()->renderCreateFieldset('m7x', array('fields' => array('body' => array('title' => 'Body', 'type' => 'bbarea'))), $model);
			};
			$model->setEditorArea('body', $draw);

			$page = '<form>'.$draw().'</form>';
			e107::wysiwyg(false);
			$posted = $this->untouchedSubmission($page, 'body');
			$model->setPostedData('body', $posted['body'])->mergePostedData(true, true, false);

			return array('given as rich text' => e107::getForm()->richTextValue($stored) !== null, 'marked' => strpos($page, " data-keeps-untouched='1'") !== false, 'stored' => $model->get('body'));
		});

		$this->assertSame(array('given as rich text' => $mayPostHtml, 'marked' => true, 'stored' => $stored), $saved);
	}

	/**
	 * @return array[] whether the merge is strict
	 */
	public function merges()
	{
		return array('strict' => array(true), 'not strict' => array(false));
	}

	/**
	 * @dataProvider merges
	 * @param bool $strict
	 */
	public function testAMergeKeepsTheStoredTextOfAnEditorAreaPostedBackUntouched($strict)
	{
		$model = $this->model(array('m7x_id' => 5, 'body' => \Test\EditorCorpus::stored('font'), 'intro' => \Test\EditorCorpus::stored('center')), array('body' => 'str', 'intro' => 'str'));
		$posted = $this->untouched();
		$posted['intro'] = str_replace('Centred', 'Edited', $posted['intro']);

		$model->setPostedData($posted)->mergePostedData($strict, true, false);

		$this->assertSame(array('m7x_id' => 5, 'body' => \Test\EditorCorpus::stored('font'), 'intro' => $this->filtered($posted['intro'], 'intro')), $model->getData());
		$this->assertNotSame(\Test\EditorCorpus::stored('font'), $this->filtered($posted['body'], 'body'), 'the filter does not give the stored text back');
		$this->assertSame(array(), $model->getPostedData(), 'what was merged is no longer posted');
		$this->assertSame(1, $this->draws, 'the editor areas were drawn once for the merge');
	}

	/**
	 * @dataProvider merges
	 * @param bool $strict
	 */
	public function testAMergeKeepsEachLanguageOfAnEditorAreaByItself($strict)
	{
		$model = $this->model(array('m7x_id' => 5, 'notes' => array('English' => \Test\EditorCorpus::stored('font'), 'French' => \Test\EditorCorpus::stored('center'))), array('notes' => 'str'));
		$posted = $this->untouched();
		$edited = $posted;
		$edited['notes']['French'] = str_replace('Centred', 'Edited', $posted['notes']['French']);

		$model->setPostedData($edited)->mergePostedData($strict, true, false);
		$this->assertSame(array('English' => \Test\EditorCorpus::stored('font'), 'French' => $this->filtered($edited['notes']['French'], 'notes')), $model->get('notes'), 'one language edited');

		$model->setPostedData($this->untouched())->mergePostedData($strict, true, false);
		$this->assertSame(array('English' => \Test\EditorCorpus::stored('font'), 'French' => $this->filtered($edited['notes']['French'], 'notes')), $model->get('notes'), 'no language edited');
		$this->assertSame(array(), $model->getPostedData());
		$this->assertNotSame(\Test\EditorCorpus::stored('font'), $this->filtered($posted['notes']['English'], 'notes'), 'the filter does not give the stored text back');
	}

	public function testAMergeFiltersAsBeforeWhereNoEditorAreaShowsAStoredText()
	{
		$data = array('m7x_id' => 0, 'body' => \Test\EditorCorpus::stored('font'), 'notes' => array('English' => \Test\EditorCorpus::stored('font')));
		$types = array('body' => 'str', 'notes' => 'json');
		$named = $this->model($data, $types);
		$posted = $this->untouched();
		$plain = $this->plainModel($data, $types);

		$named->setPostedData($posted)->mergePostedData(false, true, false);
		$plain->setPostedData($posted)->mergePostedData(false, true, false);

		$this->assertSame($plain->getData(), $named->getData(), 'a record that does not exist yet');
		$this->assertSame(0, $this->draws, 'nothing is drawn where nothing can be kept');
		$this->assertNotSame(\Test\EditorCorpus::stored('font'), $named->get('body'));

		$named->set('m7x_id', 5)->set('notes', array('English' => \Test\EditorCorpus::stored('font')));
		$plain->set('m7x_id', 5)->set('notes', array('English' => \Test\EditorCorpus::stored('font')));
		$named->setPostedData(array('notes' => $posted['notes']))->mergePostedData(false, true, false);
		$plain->setPostedData(array('notes' => $posted['notes']))->mergePostedData(false, true, false);

		$this->assertSame($plain->get('notes'), $named->get('notes'), 'languages the filter writes as one string');
		$this->assertTrue(is_string($named->get('notes')));
	}

	public function testAMergeDrawsNothingAndFiltersAsBeforeWhereEachStoredTextIsOnePhpCallsEmpty()
	{
		$data = array('m7x_id' => 5, 'body' => '0', 'notes' => array('English' => '', 'French' => '0'));
		$types = array('body' => 'str', 'notes' => 'str');
		$named = $this->model($data, $types);
		$posted = $this->untouched();
		$plain = $this->plainModel($data, $types);

		$named->setPostedData($posted)->mergePostedData(false, true, false);
		$plain->setPostedData($posted)->mergePostedData(false, true, false);

		$this->assertSame($plain->getData(), $named->getData());
		$this->assertSame(0, $this->draws, 'nothing is drawn where nothing can be kept');
	}

	public function testAMergeWhoseDrawFailsLeavesWhatWasPosted()
	{
		$model = $this->plainModel(array('m7x_id' => 5, 'body' => \Test\EditorCorpus::stored('font')), array('body' => 'str'))->setEditorArea('body', function ()
		{
			throw new RuntimeException('m7x');
		});
		$model->setPostedData(array('body' => 'posted', 'more' => array('a' => 'b')));

		try
		{
			$model->mergePostedData(false, true, false);
			$this->fail('the draw did not throw');
		}
		catch(RuntimeException $e)
		{
			$this->assertSame('m7x', $e->getMessage());
		}

		$this->assertSame(array('body' => 'posted', 'more' => array('a' => 'b')), $model->getPostedData());
		$this->assertSame(\Test\EditorCorpus::stored('font'), $model->get('body'));
	}

	/**
	 * @dataProvider merges
	 * @param bool $strict
	 */
	public function testAMergeLeavesANamedAreaThatIsNoneOfItsDataFieldsToTheSaveOfWhoeverNamedIt($strict)
	{
		$data = array('m7x_id' => 5, 'body' => \Test\EditorCorpus::stored('font'), 'aside' => \Test\EditorCorpus::stored('center'));
		$plain = $this->model($data, array('body' => 'str'));
		$named = $this->model($data, array('body' => 'str'));
		$asides = 0;
		$aside = function () use ($named, &$asides)
		{
			$asides++;

			return e107::getForm()->renderElement('aside', $named->getIfPosted('aside'), array('type' => 'bbarea'));
		};
		$named->setEditorArea('aside', $aside);
		$posted = $this->untouchedSubmission("<form><input type='hidden' name='m7x_form' value='1' />".call_user_func($this->draw).$aside().'</form>', 'm7x_form');
		unset($posted['m7x_form']);
		e107::wysiwyg(false);
		$this->draws = 0;
		$asides = 0;

		$this->assertTrue($named->keepsUntouched('aside'), 'its form marks it');

		$plain->setPostedData($posted)->mergePostedData($strict, true, false);
		$named->setPostedData($posted)->mergePostedData($strict, true, false);

		$this->assertSame(0, $asides, 'the merge draws nothing for it');
		$this->assertSame(2, $this->draws, 'each merge drew the data field once');
		$this->assertSame(\Test\EditorCorpus::stored('font'), $named->get('body'));
		$this->assertSame($plain->getData(), $named->getData(), 'the row is what it is without the naming');
		$this->assertSame($plain->getPostedData(), $named->getPostedData(), 'its posted text is left where the merge leaves any field it does not store');
	}

	/**
	 * @param array $data
	 * @param array $types the data types of its fields; every field but one named other is given the one draw
	 * @return e_front_model a model whose draw draws each of those fields as an admin form does, a field that holds an array as one editor area per language
	 */
	private function model(array $data, array $types)
	{
		$model = $this->plainModel($data, $types);
		$fields = array_diff(array_keys($types), array('other'));

		$draw = function () use ($model, $data, $fields)
		{
			$this->draws++;
			$html = '';

			foreach($fields as $key)
			{
				$shown = $model->getIfPosted($key);

				foreach(is_array($data[$key]) ? array_keys($data[$key]) : array(null) as $language)
				{
					$html .= ($language === null)
						? e107::getForm()->renderElement($key, $shown, array('type' => 'bbarea'))
						: e107::getForm()->renderElement($key.'['.$language.']', $shown[$language], array('type' => 'bbarea'));
				}
			}

			return $html;
		};

		foreach($fields as $key)
		{
			$model->setEditorArea($key, $draw);
		}

		$this->draw = $draw;

		return $model;
	}

	/**
	 * @param array $data
	 * @param array $types the data types of its fields
	 * @return e_front_model a model of $data whose id field is m7x_id, with no editor area named
	 */
	private function plainModel(array $data, array $types)
	{
		$model = new e_front_model($data);

		return $model->setFieldIdName('m7x_id')->setDataFields($types);
	}

	/**
	 * @return array what a form of the editor areas of the last {@see e_front_modelEditorAreaTest::model()} posts when nobody touches it
	 */
	private function untouched()
	{
		$form = $this->untouchedSubmission("<form><input type='hidden' name='m7x_form' value='1' />".call_user_func($this->draw).'</form>', 'm7x_form');
		$this->draws = 0;
		e107::wysiwyg(false);

		return array_diff_key($form, array('m7x_form' => 1));
	}

	/**
	 * @param string $posted
	 * @param string $field
	 * @return string the text as the model's filter stores it
	 */
	private function filtered($posted, $field)
	{
		return e107::getParser()->toDB($posted, false, false, 'model', array('type' => false, 'field' => $field));
	}
}
