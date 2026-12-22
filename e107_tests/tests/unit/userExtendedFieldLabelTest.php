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
	const NAME_WITH_BRACKETS = 'uelabelprobe.text.1}{SITENAME}{A=b';

	protected function _after()
	{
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
