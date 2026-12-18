<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

/**
 * The extended fields of {@see EditorFixtures} for the tests of a page that edits a member's extended fields; for subclasses of {@see Unit}.
 */
trait ExtendedEditorFields
{
	/**
	 * @return array[] PHP for a booted child's seed that makes whoever opens the page one kind of viewer
	 */
	public function viewers()
	{
		return array(
			'a viewer the editor gives rich text' => array(''),
			'a viewer who may not post HTML'      => array("e107::getConfig()->set('post_html', 255); "),
		);
	}

	/**
	 * @return array[] a stored text the rich-text field's box shows otherwise, the field's default, and what the box shows, which an untouched save stores, as it did before it kept untouched texts
	 */
	public function textsShownOtherwise()
	{
		return array(
			'0, which the default replaces'      => array('0', EditorFixtures::EXTENDED_DEFAULT, EditorFixtures::EXTENDED_DEFAULT),
			'blanks, which the default replaces' => array('   ', EditorFixtures::EXTENDED_DEFAULT, EditorFixtures::EXTENDED_DEFAULT),
			'a text with blanks around it'       => array("  [html]<p>Stored.</p>[/html]\n", '', '[html]<p>Stored.</p>[/html]'),
		);
	}

	/**
	 * @param int $required the field's required setting
	 */
	protected static function addRichTextField($required)
	{
		\e107::getUserExt()->user_extended_add(EditorFixtures::EXTENDED_FIELD, 'About', EUF_RICHTEXTAREA, '', '', '', $required, e_UC_PUBLIC, e_UC_MEMBER, e_UC_MEMBER);
	}

	protected static function addPlainField()
	{
		\e107::getUserExt()->user_extended_add(EditorFixtures::EXTENDED_PLAIN_FIELD, 'Motto', EUF_TEXT, '', '', '', 0, e_UC_PUBLIC, e_UC_MEMBER, e_UC_MEMBER);
	}

	/**
	 * @param string $default the rich-text field's default
	 */
	protected static function haveFieldDefault($default)
	{
		\e107::getDb()->createQueryBuilder()->update('user_extended_struct')->set('user_extended_struct_default', $default)->where('user_extended_struct_name', EditorFixtures::EXTENDED_FIELD)->execute();
	}

	/**
	 * Removes both fields where they are there.
	 */
	protected static function removeExtendedFields()
	{
		foreach(array(EditorFixtures::EXTENDED_FIELD, EditorFixtures::EXTENDED_PLAIN_FIELD) as $name)
		{
			$field = \e107::getDb()->createQueryBuilder()->select('user_extended_struct_id')->from('user_extended_struct')->where('user_extended_struct_name', $name)->fetchRow();

			if($field)
			{
				\e107::getUserExt()->user_extended_remove($field['user_extended_struct_id'], $name);
			}
		}
	}

	/**
	 * @param int    $member
	 * @param string $motto what the plain field holds for the member
	 */
	protected static function haveMotto($member, $motto)
	{
		\e107::getDb()->createQueryBuilder()->update('user_extended')->set(EditorFixtures::EXTENDED_PLAIN_COLUMN, $motto)->where('user_extended_id', $member)->execute();
	}

	/**
	 * @param int $member
	 * @return string|null what the plain field holds for the member
	 */
	protected static function storedMotto($member)
	{
		$row = \e107::getDb()->createQueryBuilder()->select(EditorFixtures::EXTENDED_PLAIN_COLUMN)->from('user_extended')->where('user_extended_id', $member)->fetchRow();

		return $row[EditorFixtures::EXTENDED_PLAIN_COLUMN];
	}

	/**
	 * Fails where the member's row or extended row holds the editor's list or a name it listed.
	 *
	 * @param int    $member
	 * @param string $listed a name the request listed under e-untouched
	 */
	protected static function assertListStoredNowhere($member, $listed)
	{
		foreach(array('user' => 'user_id', 'user_extended' => 'user_extended_id') as $table => $id)
		{
			$row = implode(' ', \e107::getDb()->createQueryBuilder()->select('*')->from($table)->where($id, $member)->fetchRow());
			self::assertStringNotContainsString('untouched', $row);
			self::assertStringNotContainsString($listed, $row);
		}
	}

	/**
	 * Fails where the page that answers a save says the page refused it.
	 *
	 * @param string $answer
	 */
	protected static function assertSaveAccepted($answer)
	{
		self::assertStringNotContainsString('s-message-error', $answer, 'the page refused the save');
	}

	/**
	 * @param string $page
	 * @param string $field the name of a control of the form
	 * @return array what the form on $page that holds $field posts when nobody touches it; fails where the form has no box for the rich-text field
	 */
	protected function extendedFieldForm($page, $field)
	{
		$form = $this->untouchedForm($page, $field);
		self::assertArrayHasKey(EditorFixtures::EXTENDED_COLUMN, $form['ue'], "the field is not on the form:\n".$page);

		return $form;
	}
}
