<?php

/*
+ ----------------------------------------------------------------------------+
|     e107 website system
|
|     Copyright (C) 2008-2013 e107 Inc 
|     http://e107.org
|
|     Released under the terms and conditions of the
|     GNU General Public License (http://gnu.org).
|		
|	  Generic File Request Script. 
|
+----------------------------------------------------------------------------+
*/



require_once("class2.php");

if (!e_QUERY || isset($_POST['userlogin'])) 
{
	e107::redirect();
	exit();
}


// Media-Manager direct file download. 

if(!empty(\e107\Http\Request::getStringParam($_GET, 'file'))) // eg. request.php?file=1
{
	$sql = e107::getDb();
	$qb = $sql->createQueryBuilder();
	$qb->select('media_url')->from('core_media');

	if(is_numeric($_GET['file']))
	{
		$qb->where('media_id', (int) $_GET['file']);
	}
	else // @see $tp->toFile()
	{
		$srch = array(
			'{e_MEDIA_FILE}' => 'e_MEDIA_FILE/',
			'{e_PLUGIN}' => 'e_PLUGIN/'
		);

		$fileName = str_replace($srch,array_keys($srch),$_GET['file']);

		$qb->where('media_url', e107::getParser()->filter($fileName));
	}

	$qb->where(\e107\Userclass\Membership::current()->predicateOrBlank('media_userclass'))->setMaxResults(1);

	$row = $qb->fetchRow();
	$path = empty($row) ? false : e_media::resolveRequestPath(e107::getFile(), e107::getParser()->replaceConstants($row['media_url']));

	if($path !== false && !(new \e107\Media\DownloadAccess($sql, e107::getParser()))->withholds($path))
	{
		e107::getFile()->send($path, array('roots' => e_media::getRequestRoots()));
	}
	else
	{
		require_once(HEADERF);
		echo e107::getMessage()->addError(LAN_DOWNLOAD_NO_PERMISSION)->render();
		require_once(FOOTERF);
	}

}
elseif(e107::isInstalled('download')) //BC Legacy Support. (Downloads Plugin)
{
	e107::getRedirect()->redirect(e_PLUGIN."download/request.php?".e_QUERY);
}

exit(); 



?>