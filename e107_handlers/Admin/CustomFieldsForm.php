<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace e107\Admin;

/**
 * Custom fields that a group defines for its records, as a chapter does for its pages, on the form of an {@see \e_admin_ui} that keeps the values in one column; its constructor hands them their services through {@see CustomFieldsForm::useCustomFields()}.
 */
trait CustomFieldsForm
{
	/** @var \e_customfields */
	private $customFieldsHandler;

	/** @var \e_jsmanager */
	private $customFieldsJs;

	/** @var \e_ajax */
	private $customFieldsAjax;

	/**
	 * Hands the form the services its custom fields use, which the host's constructor does before {@see \e_admin_controller::init()} runs.
	 *
	 * @param \e_customfields $fields the instance the rest of the form uses
	 * @param \e_jsmanager $js
	 * @param \e_ajax $ajax
	 * @return void
	 */
	protected function useCustomFields(\e_customfields $fields, \e_jsmanager $js, \e_ajax $ajax)
	{
		$this->customFieldsHandler = $fields;
		$this->customFieldsJs = $js;
		$this->customFieldsAjax = $ajax;
	}

	/**
	 * Puts the fields a group defines on the form, on their own tab, which is hidden when the group defines none.
	 *
	 * @param string $column the column that holds a record's values, e.g. 'page_fields'
	 * @param string|array|null $definitions the group's fields as stored
	 * @return void
	 */
	protected function showCustomFields($column, $definitions)
	{
		$fields = $this->customFieldsHandler;

		if(!empty($definitions))
		{
			$fields->loadConfig($definitions);
		}
		else
		{
			$this->customFieldsJs->inlineCSS('.nav-tabs li '.$this->customFieldsTabLink().' { display: none; }');
		}

		$fields->setAdminUIConfig($column, $this);
	}

	/**
	 * @param string $mode the mode of the form the group dropdown is on, e.g. 'page'
	 * @param string $action the action {@see CustomFieldsForm::answerCustomFieldsReload()} answers, e.g. 'chapter-change'
	 * @return array the 'ajax' writeParms of the group dropdown, which refills the custom fields tab when it changes
	 */
	protected function customFieldsReload($mode, $action)
	{
		return array('src' => e_SELF.'?mode='.$mode.'&action='.$action, 'target' => $this->customFieldsTabPane());
	}

	/**
	 * Answers the group dropdown's request to refill the custom fields tab with the fields of the group chosen, as no group when the post is not a single value, and ends the request; any other request passes.
	 *
	 * @param string $action the action given to {@see CustomFieldsForm::customFieldsReload()}
	 * @param string $dropdown the group dropdown's field name, e.g. 'page_chapter'
	 * @param string $column the column that holds a record's values
	 * @param array $definitions each group's fields as stored, by the group's id
	 * @return void
	 */
	protected function answerCustomFieldsReload($action, $dropdown, $column, array $definitions)
	{
		$request = $this->getRequest();
		$group = $this->getPosted($dropdown);

		if(!e_AJAX_REQUEST || $group === null || $request->canonicalizeAction($this->getAction()) !== $request->canonicalizeAction($action))
		{
			return;
		}

		$this->showCustomFields($column, is_scalar($group) ? varset($definitions[$group]) : null);
		$this->sendCustomFieldsTab();
	}

	/**
	 * Sends the custom fields tab that {@see CustomFieldsForm::showCustomFields()} put on the form, and ends the request.
	 *
	 * @return void
	 */
	private function sendCustomFieldsTab()
	{
		$fields = $this->customFieldsHandler;
		$ui = $this->getUI();
		$text = $ui->renderCreateFieldset($ui->getElementId().'-create', array('tabs' => $this->getTabs(), 'legend' => '', 'fields' => $this->getFields()), $this->getModel(), $fields->getTabId());
		$link = $this->customFieldsTabLink();
		$ajax = $this->customFieldsAjax;

		$ajax->response(array(
			$ajax->commandInvoke($link, empty($text) ? 'fadeOut' : 'fadeInAdminTab'),
			$ajax->commandInvoke($link, 'html', array($fields->getTabLabel())),
			$ajax->commandInvoke($this->customFieldsTabPane(), 'html', array(empty($text) ? '' : $text)),
		));
		exit;
	}

	/**
	 * Judges the addresses a save puts in url fields, through {@see \e_admin_controller_ui::maySaveLinkAddresses()}: each field of the group the save stores the record in, and each one the group it leaves holds that the other does not define, as the form holds them.
	 *
	 * @param string $column the column that holds a record's values
	 * @param array $values the values the save stores, by key
	 * @param string|array|null $to the fields of the group the save stores the record in, as stored
	 * @param string|array|null $from the fields of the group the record is stored in, null for a new one
	 * @param array $passing the stored values that pass unjudged where the save leaves them unchanged, by key
	 * @param string|null $record what a refusal names the record by where the form does not show it, as in a list batch
	 * @return bool whether this administrator may save every address the save puts in those fields
	 */
	protected function mayHoldCustomFieldLinks($column, array $values, $to, $from, array $passing, $record = null)
	{
		$judged = self::urlTitles(array_replace($this->customFieldDefinitions($from), $this->customFieldDefinitions($to)));
		$declared = $this->fields;
		$names = array();
		$new = array();
		$old = array();

		foreach($judged as $key => $title)
		{
			$name = $column.'__'.$key;
			$names[] = $name;

			if($record !== null)
			{
				$this->fields[$name]['title'] = $title.' ('.$record.')';
			}

			if(isset($values[$key]))
			{
				$new[$name] = $values[$key];
			}

			if(isset($passing[$key]))
			{
				$old[$name] = $passing[$key];
			}
		}

		$allowed = $this->maySaveLinkAddresses($names, $new, $old);
		$this->fields = $declared;

		return $allowed;
	}

	/**
	 * @param string|array|null $definitions a group's fields as stored
	 * @return string[] key => title of each of its url fields
	 */
	private function customUrlFields($definitions)
	{
		return self::urlTitles($this->customFieldDefinitions($definitions));
	}

	/**
	 * @param string|array|null $definitions a group's fields as stored
	 * @return array key => definition of each of its fields
	 */
	private function customFieldDefinitions($definitions)
	{
		return empty($definitions) ? array() : $this->customFieldsHandler->loadConfig($definitions)->getConfig();
	}

	/**
	 * @param array $definitions key => definition
	 * @return string[] key => title of each url field among them
	 */
	private static function urlTitles(array $definitions)
	{
		$titles = array();

		foreach($definitions as $key => $field)
		{
			if(varset($field['type']) === 'url')
			{
				$titles[$key] = varset($field['title'], $key);
			}
		}

		return $titles;
	}

	/**
	 * @return string the selector of the custom fields tab's pane
	 */
	private function customFieldsTabPane()
	{
		return '#'.$this->customFieldsHandler->getTabId();
	}

	/**
	 * @return string the selector of the link that opens the custom fields tab
	 */
	private function customFieldsTabLink()
	{
		return 'a[href="'.$this->customFieldsTabPane().'"]';
	}
}
