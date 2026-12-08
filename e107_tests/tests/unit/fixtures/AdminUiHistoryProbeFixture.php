<?php

/**
 * Probe subclass recording what the submit path hands to
 * {@see e_admin_controller_ui::backupToHistory()}, and exposing the snapshot read on its own.
 *
 * e_HANDLER.'admin_ui.php' must already be loaded when this file is included;
 * see AdminUiSearchfieldProbeFixture for why the fixture lives in its own file.
 */
class AdminUiHistoryProbeFixture extends e_admin_controller_ui
{
	/** @var array one entry per backupToHistory() call */
	public $backups = array();

	/** @var AdminUiHistorySpyModel */
	public $spyModel;

	/** @var array stands in for the request's posted data */
	public $posted = array('etrigger_submit' => 'update');

	/** @var bool what the archive write answers, as a failed INSERT answers false */
	public $backupAnswer = true;

	public function __construct($table, $pid, $spyModel)
	{
		$this->table = $table;
		$this->pid = $pid;
		$this->spyModel = $spyModel;
		$this->setRequest(new e_admin_request('mode=main&action=edit'));
	}

	public function getModel()
	{
		return $this->spyModel;
	}

	public function getPosted($key = null, $default = null)
	{
		if($key === null)
		{
			return $this->posted;
		}

		return isset($this->posted[$key]) ? $this->posted[$key] : $default;
	}

	public function probeSubmit()
	{
		return $this->_manageSubmit();
	}

	public function probeSnapshot($id)
	{
		return $this->historySnapshot($this->table, $this->pid, $id);
	}

	protected function backupToHistory($table, $pid, $id, $action, $data, $posted = true)
	{
		$this->backups[] = array(
			'table'  => $table,
			'pid'    => $pid,
			'id'     => $id,
			'action' => $action,
			'data'   => $data,
			'posted' => $posted,
		);

		return $this->backupAnswer;
	}
}

/**
 * Probe running the real {@see e_admin_controller_ui::backupToHistory()} and {@see e_admin_controller_ui::archiveBeforeChange()}, so the write itself is measured.
 */
class AdminUiHistoryInsertProbeFixture extends e_admin_controller_ui
{
	public function __construct($table, $pid)
	{
		$this->table = $table;
		$this->pid = $pid;
	}

	public function probeArchive($id, array $data, $action = 'update', $sessionMessage = false)
	{
		return $this->archiveBeforeChange($this->table, $this->pid, $id, $action, $data, $sessionMessage);
	}

	public function probeBackup($id, array $data)
	{
		return $this->backupToHistory($this->table, $this->pid, $id, 'delete', $data, false);
	}
}

/**
 * A model holding what an observer left in it, whose merge puts the values the save will write into it.
 */
class AdminUiHistorySpyModel
{
	/** @var bool when true the merge copies nothing, as it does on a validation failure */
	public $refuseMerge = false;

	private $pid;
	private $id;
	private $inModel;
	private $written;
	private $table;
	private $merged = false;

	public function __construct($table, $pid, $id, array $inModel, array $written)
	{
		$this->table = $table;
		$this->pid = $pid;
		$this->id = $id;
		$this->inModel = $inModel;
		$this->written = $written;
	}

	public function getData()
	{
		return $this->merged ? array_merge($this->inModel, $this->written) : $this->inModel;
	}

	public function getId()
	{
		return $this->id;
	}

	public function getFieldIdName()
	{
		return $this->pid;
	}

	public function setPostedData($data)
	{
		return $this;
	}

	public function mergePostedData($strict = true, $sanitize = true, $validate = true)
	{
		if(!$this->refuseMerge)
		{
			$this->merged = true;
		}

		return $this;
	}

	public function save($from_post = true, $force = false)
	{
		if($from_post)
		{
			$this->mergePostedData(false, true, true);
		}

		if(!$this->merged)
		{
			return false;
		}

		$update = e107::getDb()->createQueryBuilder()->update($this->table);

		foreach($this->written as $field => $value)
		{
			$update->setTyped($field, $value, 'string');
		}

		$update->where($this->pid, $this->id)->execute();

		return true;
	}

	public function hasError()
	{
		return true;
	}

	public function setMessages($session = false)
	{
		return $this;
	}
}

/**
 * Probe recording what the single-delete trigger archives, with a tree model of its own.
 */
class AdminUiHistoryDeleteProbeFixture extends e_admin_ui
{
	use \Test\HoldsEveryAdminRoute;

	/** @var array one entry per backupToHistory() call */
	public $backups = array();

	/** @var AdminUiHistoryTreeStub */
	public $treeStub;

	/** @var array ids whose archive write fails, as {@see e_admin_controller_ui::backupToHistory()} answers false where the insert did */
	public $archiveFailsFor = array();

	/** @var array the table of each {@see e_admin_controller_ui::historySnapshot()} read */
	public $snapshotReads = array();

	/** @var bool what {@see e_admin_ui::beforeDelete()} answers */
	public $beforeDeleteAgrees = true;

	/** @var string|false what a listener on the before-delete event answers; anything but false halts the delete */
	private $beforeDeleteHalt = false;

	public function __construct($table, $pid, $node = null)
	{
		$this->table = $table;
		$this->pid = $pid;
		$this->treeStub = new AdminUiHistoryTreeStub($node);
		$this->_tree_model = $this->treeStub;
	}

	/**
	 * Gives the page an event name, so the before-delete event fires, and has its listener answer $halt.
	 *
	 * @param string|false $halt
	 */
	public function haltBeforeDeleteWith($halt)
	{
		$this->eventName = 'history_probe';
		$this->beforeDeleteHalt = $halt;
	}

	public function beforeDelete($data, $id)
	{
		return $this->beforeDeleteAgrees;
	}

	protected function triggerEvent($triggerName, $_posted, $old_data, $id)
	{
		return $triggerName === 'admin_history_probe_delete' ? $this->beforeDeleteHalt : false;
	}

	public function getPosted($key = null, $default = null)
	{
		return $default;
	}

	public function probeBatchDelete(array $selected)
	{
		return $this->handleListDeleteBatch($selected);
	}

	protected function backupToHistory($table, $pid, $id, $action, $data, $posted = true)
	{
		$this->backups[] = array(
			'table'  => $table,
			'pid'    => $pid,
			'id'     => $id,
			'action' => $action,
			'data'   => $data,
			'posted' => $posted,
		);

		return !in_array($id, $this->archiveFailsFor);
	}

	protected function historySnapshot($table, $pid, $id)
	{
		$this->snapshotReads[] = $table;

		return parent::historySnapshot($table, $pid, $id);
	}
}

/**
 * A tree model that answers every id with the node it was given, or with none.
 */
class AdminUiHistoryTreeStub
{
	/** @var array ids passed to delete() */
	public $deleted = array();

	/** @var bool what delete() answers, as the tree model answers false for a row it could not remove */
	public $deleteReturns = true;

	private $node;

	public function __construct($node = null)
	{
		$this->node = $node;
	}

	public function getNode($id)
	{
		return $this->node;
	}

	public function delete($id)
	{
		$this->deleted[] = $id;

		return $this->deleteReturns;
	}

	public function setMessages($session = false)
	{
		return $this;
	}
}

/**
 * A tree node holding what an observer left in it, as the delete paths read it.
 */
class AdminUiHistoryNodeStub
{
	private $data;

	public function __construct(array $data)
	{
		$this->data = $data;
	}

	public function getData()
	{
		return $this->data;
	}
}
