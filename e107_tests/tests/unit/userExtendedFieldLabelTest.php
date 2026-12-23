<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * {USER_EXTENDED_ALL} prints each extended field's label beside its value on the profile page, and reads neither the label nor the field's name as template text.
 */
class userExtendedFieldLabelTest extends \Test\Unit
{
	const FIELD = 'uelabelprobe';
	const CATEGORY = 'uelabelcategory';
	const TERM = 'UELABEL_LAN_STAR';
	const NAME_WITH_BRACKETS = 'uelabelprobe.text.1}{SITENAME}{A=b';

	/** @var int */
	private $categoryId = 0;

	protected function _after()
	{
		e107::getDb()->createQueryBuilder()->delete('user_extended_struct')->where('user_extended_struct_id', $this->categoryId)->execute();
		e107::getDb()->createQueryBuilder()->delete('user_extended_struct')->where('user_extended_struct_name', self::NAME_WITH_BRACKETS)->execute();

		$ue = $this->reloadedFields();
		$fields = $ue->user_extended_get_fieldList('', 'user_extended_struct_name');

		if(isset($fields[self::FIELD]))
		{
			$ue->user_extended_remove($fields[self::FIELD]['user_extended_struct_id'], self::FIELD);
			$this->reloadedFields();
		}
	}

	/**
	 * @return e107_user_extended
	 */
	private function reloadedFields()
	{
		$ue = e107::getUserExt();
		$ue->fieldDefinitions = array();
		$ue->init();

		return $ue;
	}

	/**
	 * @param string $label
	 */
	private function addField($label)
	{
		e107::getUserExt()->user_extended_add(self::FIELD, $label, EUF_TEXT, '', '', '', 0, e_UC_PUBLIC, e_UC_MEMBER, e_UC_MEMBER);
		$this->reloadedFields();
	}

	/**
	 * @param string $name of a field or a category
	 * @param string $label as the column holds it
	 * @param string $newName as the column holds it
	 * @return int the row's id
	 */
	private function store($name, $label, $newName = '')
	{
		$db = e107::getDb();
		$id = $this->categoryId ?: (int) $db->createQueryBuilder()->select('user_extended_struct_id')->from('user_extended_struct')
			->where('user_extended_struct_name', $name)->fetchOne();
		$db->createQueryBuilder()->update('user_extended_struct')
			->set('user_extended_struct_text', $label)->set('user_extended_struct_name', $newName ?: $name)
			->where('user_extended_struct_id', $id)->execute();

		if($name === self::CATEGORY)
		{
			$this->categoryId = $id;
		}

		return $id;
	}

	/**
	 * @return string
	 */
	private function profileFields()
	{
		$sc = e107::getScBatch('user');
		$sc->setVars(array('user_id' => 1));

		return $sc->sc_user_extended_all();
	}

	/**
	 * @dataProvider labels
	 * @param string $label
	 */
	public function testALabelPrintsAsItWasTyped($label)
	{
		$this->addField($label);

		self::assertStringContainsString('>' . $label . '</div>', $this->profileFields());
	}

	/**
	 * @return array
	 */
	public function storedLabels()
	{
		defined(self::TERM) || define(self::TERM, '<i class="fa fa-star"></i> Star');

		return array(
			'a language term'           => array(self::TERM, constant(self::TERM)),
			'text'                      => array('Tom&#039;s &quot;R&amp;D&quot; 50%25', 'Tom&#039;s &quot;R&amp;D&quot; 50%25'),
			'formatting'                => array('Home <b>town</b>', 'Home <b>town</b>'),
			'quotes stored as entities' => array('Home <em class=&quot;kept&quot; title=&quot;x onclick y&quot;>town</em>', 'Home <em class="kept" title="x onclick y">town</em>'),
			'a handler'                 => array('Home <em class=&quot;kept&quot; onclick=&quot;go()&quot;>town</em>', 'Home <em class="kept">town</em>'),
			'a script'                  => array('Home <b>town</b><script>go()</script>', 'Home <b>town</b>'),
		);
	}

	/**
	 * @dataProvider storedLabels
	 * @param string $stored
	 * @param string $printed
	 */
	public function testAStoredLabelIsReadyToPrint($stored, $printed)
	{
		$this->addField('Home town');
		$this->store(self::FIELD, $stored);

		self::assertSame($printed, $this->reloadedFields()->getFieldLabel(self::FIELD));
		self::assertStringContainsString('>' . e107::getParser()->toHTML($printed, false, 'defs') . '</div>', $this->profileFields());

		$model = new e_user_extended_structure_model(array('user_extended_struct_type' => EUF_TEXT, 'user_extended_struct_text' => $stored));
		self::assertSame($printed, $model->getLabel());

		e107::getUserStructure()->loadBatch(true);
		$member = new e_user_extended_model(new e_system_user(array('user_id' => 1)));
		$member->setId(1)->saveDebug(true);
		$rules = $member->getValidationRules() + $member->getOptionalRules();
		self::assertSame($printed, $rules['user_' . self::FIELD][2]);
	}

	public function testASettingsTemplateIsFilledOnce()
	{
		$this->addField('Home <em title="{FIELDVAL} {HIDEFIELD}">town</em>');
		$fields = $this->reloadedFields()->getFields();
		$box = e107::getUserExt()->user_extended_edit($fields[self::FIELD], '{REQUIRED}');

		self::assertSame('Home <em title="{FIELDVAL} {HIDEFIELD}">town</em>|' . $box, $this->settingsField('{FIELDNAME}|{FIELDVAL}', '<b>{FIELDNAME}</b>', '{REQUIRED}'));
	}

	public function testATemplateForARequiredFieldMayNameEveryPlace()
	{
		e107::getUserExt()->user_extended_add(self::FIELD, 'Home town', EUF_TEXT, '^,^^,^^,^1^,^^,^', '', '', 1, e_UC_PUBLIC, e_UC_MEMBER, e_UC_MEMBER);
		$fields = $this->reloadedFields()->getFields();
		$box = e107::getUserExt()->user_extended_edit($fields[self::FIELD], 'Oslo');
		$hide = e107::getUserExt()->user_extended_hide($fields[self::FIELD], false);
		$mark = "<span class='required'><!-- empty --></span>";

		self::assertSame(
			"<p><b>Home town</b>$mark$hide$box</p>$box$hide$mark",
			$this->settingsField('<p>{FIELDNAME}</p>{FIELDVAL}{HIDEFIELD}{REQUIRED}', '<b>{FIELDNAME}</b>{REQUIRED}{HIDEFIELD}{FIELDVAL}', 'Oslo')
		);
	}

	/**
	 * @param string $template
	 * @param string $required the template for the label of a required field
	 * @param string $answer the member's
	 * @return string the field as the settings page shows it
	 */
	private function settingsField($template, $required, $answer)
	{
		$sc = e107::getScBatch('usersettings');
		$sc->setVars(array('user_id' => 1, 'user_hidden_fields' => '', 'user_' . self::FIELD => $answer));
		$sc->reset();
		$sc->legacyTemplate = array('USEREXTENDED_FIELD' => $template, 'REQUIRED_FIELD' => $required);
		$text = $sc->sc_userextended_field(self::FIELD);
		$sc->legacyTemplate = array();

		return $text;
	}

	/**
	 * @dataProvider storedLabels
	 * @param string $stored
	 * @param string $printed
	 */
	public function testACategorysLabelAndNameAreReadyToPrint($stored, $printed)
	{
		$ue = e107::getUserExt();
		$ue->user_extended_add(self::CATEGORY, 'Probe', 0, '', '', '', 0, e_UC_PUBLIC, e_UC_PUBLIC, e_UC_PUBLIC);
		$id = $this->store(self::CATEGORY, $stored);
		$expected = ($stored === self::TERM) ? $stored : $printed;

		foreach(array('user_extended_struct_text', 'user_extended_struct_name') as $column)
		{
			$this->reloadedFields();
			$loaded = $ue->getCategories();
			$byId = $ue->user_extended_get_categories();
			$listed = array_column($ue->user_extended_get_categories(false), $column, 'user_extended_struct_id');

			self::assertSame($expected, $loaded[$id][$column]);
			self::assertSame($expected, $byId[$id][0][$column]);
			self::assertSame($expected, $listed[$id]);

			$this->store(self::CATEGORY, '', $stored);
		}
	}

	public function testANameInCurlyBracketsIsLeftOut()
	{
		$this->addField('Home town');
		$withoutTheName = $this->profileFields();

		$field = e107::getUserExt()->user_extended_get_fieldList('', 'user_extended_struct_name');
		$field = $field[self::FIELD];
		unset($field['user_extended_struct_id']);
		$field['user_extended_struct_name'] = self::NAME_WITH_BRACKETS;
		e107::getDb()->createQueryBuilder()->insert('user_extended_struct')->values($field)->execute();
		$this->reloadedFields();

		$text = $this->profileFields();

		self::assertSame($withoutTheName, $text);
		self::assertStringContainsString('>Home town</div>', $text);
	}

	/**
	 * @return array
	 */
	public function labels()
	{
		return array(
			'an ordinary label'          => array('Home town'),
			'a label in curly brackets'  => array('{SITENAME}'),
			'curly brackets in a label'  => array('Home {SITEURL=x} town'),
		);
	}
}
