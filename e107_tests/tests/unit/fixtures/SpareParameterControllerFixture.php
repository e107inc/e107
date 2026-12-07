<?php

/**
 * A front controller whose item action takes two names from $_GET, a colour of up to twenty characters and a whole size, for eRouterTest.
 */
class SpareParameterControllerFixture extends eControllerFront
{
	protected $filter = array('item' => array('colour' => array('str', '1:20'), 'size' => array('int', '1:9')));
}
