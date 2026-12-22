<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A custom field of type bbarea posted back as the page form drew it is stored again with the level recorded for it; read from the form's own draw of the values {@see e_customfields::setAdminUIData()} gives the page's model, here an admin UI page built in process.
 */
class e_customfieldsDrawnFormTest extends \Test\Unit
{
	use \Test\EditorAreas;

	/** @var e_customfields */
	private $cf;

	/** @var int how often the page's form drew its custom fields */
	private $draws = 0;

	protected function _before()
	{
		require_once(e_HANDLER.'admin_ui.php');

		$this->cf = $this->handler();
		$this->draws = 0;
	}

	/**
	 * @return array[] the levels recorded for the stored values, none at all for null
	 */
	public function levels()
	{
		return array(
			'each with a level' => array(array('line' => 2, 'box' => 2)),
			'none recorded' => array(null),
		);
	}

	/**
	 * @dataProvider levels
	 * @param array|null $levels
	 */
	public function testAnEditorFieldSavedUntouchedKeepsItsBytesAndItsLevel($levels)
	{
		$stored = self::values() + (($levels === null) ? array() : array('__trust__' => $levels));

		$this->assertSame($stored, $this->savedBy(e_UC_PUBLIC, e_UC_NOBODY, $stored));
		$this->assertSame(1, $this->draws, 'the page form drew the editor field once');
	}

	public function testAValueWithNoLevelPostedBackUntouchedByAnAuthorWhoMayPostScriptIsStoredWithNoLevel()
	{
		$this->assertSame(self::values(), $this->savedBy(e_UC_PUBLIC, e_UC_PUBLIC, self::values()));
	}

	public function testALevelSentInTheRequestIsIgnored()
	{
		$stored = self::values() + array('__trust__' => array('line' => 0));

		$saved = $this->savedBy(e_UC_PUBLIC, e_UC_NOBODY, $stored, function (array $posted)
		{
			return array(
				'k4w2_fields'            => array('__trust__' => array('line' => 2, 'box' => 2)),
				'k4w2_fields____trust__' => '2',
				'k4w2_fields__line'      => 'Edited <b>line</b>',
			) + $posted;
		});

		$this->assertSame(array('line' => e107::getParser()->toDB('Edited <b>line</b>')) + self::values() + array('__trust__' => array('line' => 1)), $saved);
	}

	public function testAStoredZeroPostedBackUntouchedIsStoredAgainWithItsLevelAsBefore()
	{
		$stored = array('line' => '0', 'box' => '0', '__trust__' => array('line' => 2, 'box' => 2));
		$saved = $this->savedBy(e_UC_PUBLIC, e_UC_NOBODY, $stored);

		$this->assertSame(array('line' => '0', 'box' => '0'), array_intersect_key($saved, $stored['__trust__']));
		$this->assertSame($stored['__trust__'], array_intersect_key($saved['__trust__'], $stored['__trust__']));
		$this->assertSame(0, $this->draws, 'nothing is drawn where no stored value is a text to keep');
	}

	public function testACreateAndAnInlineEditDrawNothingAndSaveWhatTheyWouldWithoutThePage()
	{
		$values = self::values();
		$posted = array();

		foreach($values as $key => $value)
		{
			$posted['k4w2_fields__'.$key] = $value;
		}

		$saved = $this->withPostClasses(e_UC_PUBLIC, e_UC_NOBODY, function () use ($values, $posted)
		{
			$this->page(array(), 0);
			$create = $this->cf->processDataPost('k4w2_fields', $posted);

			$edited = $this->page($values);
			$edited->getModel()->setPostedData(array('k4w2_fields__box' => $values['box']));
			$inline = $this->cf->processDataPost('k4w2_fields', array('k4w2_fields__box' => $values['box']));
			$plain = $this->handler()->loadConfig(self::config());

			return array(
				'create'          => $create,
				'create, no page' => $plain->loadData('')->processDataPost('k4w2_fields', $posted),
				'inline'          => $inline,
				'inline, no page' => $plain->loadData(json_encode($values))->processDataPost('k4w2_fields', array('k4w2_fields__box' => $values['box'])),
			);
		});

		$this->assertSame(0, $this->draws);
		$this->assertSame($saved['create, no page'], $saved['create']);
		$this->assertSame($saved['inline, no page'], $saved['inline']);
		$this->assertSame(array_fill_keys(array_keys($values), 1), $saved['create']['k4w2_fields']['__trust__'], 'a create stores each value at its author\'s level');
	}

	/**
	 * @return array[] the text the page's model holds for the editor field once the page is loaded, null for the one it was loaded with; the type the page declares the field with; and the value the model holds as posted for it, null for none
	 */
	public function pagesNotDrawingTheStoredText()
	{
		return array(
			'its model holds another text'          => array('Another text', 'bbarea', null),
			'it declares the field as a text area'  => array(null, 'textarea', null),
			'its model holds a value posted for it' => array(null, 'bbarea', 'Posted text'),
		);
	}

	/**
	 * @dataProvider pagesNotDrawingTheStoredText
	 * @param string|null $held
	 * @param string      $type
	 * @param string|null $posted
	 */
	public function testAnEditorFieldThePageDoesNotDrawFromItsStoredTextIsNotDrawnAndIsStoredAsTheHandlerStoresItWithoutThePage($held, $type, $posted)
	{
		$stored = self::values() + array('__trust__' => array('line' => 0, 'box' => 2));

		$saved = $this->withEditorPreference(function () use ($stored, $held, $type, $posted)
		{
			return $this->withPostClasses(e_UC_PUBLIC, e_UC_NOBODY, function () use ($stored, $held, $type, $posted)
			{
				$ui = $this->page($stored);
				$ui->getModel()->set('k4w2_fields__box', ($held === null) ? $ui->getModel()->get('k4w2_fields__box') : $held);
				$ui->setFieldAttr('k4w2_fields__box', 'type', $type);

				if($posted !== null)
				{
					$ui->getModel()->setPostedData('k4w2_fields__box', $posted);
				}

				$untouched = $this->formPostedBack($ui);
				$edited = array('k4w2_fields__box' => '<p>Edited</p>') + $untouched;
				$plain = $this->handler()->loadConfig(self::config());

				return array(
					'untouched'          => $this->cf->processDataPost('k4w2_fields', $untouched),
					'untouched, no page' => $plain->loadData(json_encode($stored))->processDataPost('k4w2_fields', $untouched),
					'listed'             => $this->withRequestListing(array('k4w2_fields__box'), function () use ($edited)
					{
						return $this->cf->processDataPost('k4w2_fields', $edited);
					}),
					'listed, no page'    => $plain->loadData(json_encode($stored))->processDataPost('k4w2_fields', $edited),
				);
			});
		});

		$this->assertSame(0, $this->draws, 'the page form drew nothing');
		$this->assertSame($saved['untouched, no page'], $saved['untouched']);
		$this->assertSame($saved['listed, no page'], $saved['listed']);
	}

	public function testAnEditorFieldWhoseKeyHoldsTheSeparatorOfAPostedNameIsNotDrawnNotNamedAndIsStoredAsTheHandlerStoresItWithoutThePage()
	{
		$config = array('my__box' => array('title' => 'Box', 'type' => 'bbarea', 'writeParms' => '', 'help' => ''));
		$stored = array('my__box' => \Test\EditorCorpus::stored('font'), '__trust__' => array('my__box' => 2));

		$saved = $this->withEditorPreference(function () use ($config, $stored)
		{
			return $this->withPostClasses(e_UC_PUBLIC, e_UC_NOBODY, function () use ($config, $stored)
			{
				$ui = $this->page($stored, 5, $config);
				$untouched = $this->formPostedBack($ui);
				self::assertSame($stored['my__box'], $ui->getModel()->get('k4w2_fields__my__box'), 'precondition: the page shows the stored text');

				return array(
					'named'              => $ui->getModel()->keepsUntouched('k4w2_fields__my__box'),
					'untouched'          => $this->cf->processDataPost('k4w2_fields', $untouched),
					'untouched, no page' => $this->handler()->loadConfig($config)->loadData(json_encode($stored))->processDataPost('k4w2_fields', $untouched),
				);
			});
		});

		$this->assertFalse($saved['named'], 'the field is named to the page\'s model');
		$this->assertSame(0, $this->draws, 'the page form drew nothing');
		$this->assertSame($saved['untouched, no page'], $saved['untouched']);
	}

	/**
	 * @return array the chapter's fields: an editor field, and a one-line field beside it
	 */
	private static function config()
	{
		return array(
			'line' => array('title' => 'Line', 'type' => 'text', 'writeParms' => '', 'help' => ''),
			'box'  => array('title' => 'Box', 'type' => 'bbarea', 'writeParms' => '', 'help' => ''),
		);
	}

	/**
	 * @return array a value for each field of {@see e_customfieldsDrawnFormTest::config()}, which a save by an author who may post HTML but not script records at a level of its own where it does not keep it
	 */
	private static function values()
	{
		return array(
			'line' => 'Lead [p][/p]<b>bold</b> &amp; more',
			'box'  => \Test\EditorCorpus::stored('font'),
		);
	}

	/**
	 * @return e_customfields a handler of its own, with no page
	 */
	private function handler()
	{
		$cf = $this->make('e_customfields');
		$cf->__construct();

		return $cf;
	}

	/**
	 * @param array      $stored the values a record holds, by key, __trust__ among them
	 * @param int        $id     the record's id, 0 for a new one
	 * @param array|null $config the chapter's fields, null for those of {@see e_customfieldsDrawnFormTest::config()}
	 * @return e_admin_ui an admin UI page with the chapter's fields on its form, whose model holds the record, loaded as a page loads it; its form counts its draws
	 */
	private function page(array $stored, $id = 5, $config = null)
	{
		$model = new e_admin_model(array('k4w2_id' => $id));
		$model->setFieldIdName('k4w2_id');
		$draws = &$this->draws;
		$form = $this->make('e_admin_form_ui', array('renderCreateFieldset' => function ($fieldset, $fdata, $drawn, $tab = 0) use (&$draws)
		{
			$draws++;

			return e107::getForm()->renderCreateFieldset($fieldset, $fdata, $drawn, $tab);
		}));
		$ui = $this->make('e_admin_ui', array('addTab' => function () {}, 'getModel' => $model, 'getUI' => $form));

		$this->cf->loadConfig(($config === null) ? self::config() : $config)->setAdminUIConfig('k4w2_fields', $ui);
		$this->cf->loadData($stored ? json_encode($stored) : '');

		if($id)
		{
			$this->cf->setAdminUIData('k4w2_fields', $ui);
		}

		return $ui;
	}

	/**
	 * @param e_admin_ui $ui
	 * @return array what the page's form posts when nobody touches it, its custom fields drawn by the form from the page's model
	 */
	private function formPostedBack(e_admin_ui $ui)
	{
		$fields = array_intersect_key($ui->getFields(), array_flip(preg_grep('/^k4w2_fields__/', array_keys($ui->getFields()))));
		$posted = $this->untouchedSubmission("<form><input type='hidden' name='k4w2_title' value='Title' />".e107::getForm()->renderCreateFieldset('k4w2', array('fields' => $fields), $ui->getModel(), false).'</form>', 'k4w2_title');
		e107::wysiwyg(false);

		return $posted;
	}

	/**
	 * @param int           $html   the class that may post HTML
	 * @param int           $script the class that may post script
	 * @param array         $stored the values the record holds, __trust__ among them
	 * @param callable|null $post   takes the untouched post and gives the one to save
	 * @return array the record's custom field values as the save stores them, with the editor preference on, its form posted back as a browser posts it
	 */
	private function savedBy($html, $script, array $stored, $post = null)
	{
		return $this->withEditorPreference(function () use ($html, $script, $stored, $post)
		{
			return $this->withPostClasses($html, $script, function () use ($stored, $post)
			{
				$posted = $this->formPostedBack($this->page($stored));
				$posted = $post ? call_user_func($post, $posted) : $posted;

				$saved = $this->cf->processDataPost('k4w2_fields', $posted);

				return $saved['k4w2_fields'];
			});
		});
	}
}
