<?php
/**
 * Stand in for a database server that refuses the connection: print the port, then answer one connection with an error carrying $argv[1].
 */
$server = stream_socket_server('tcp://127.0.0.1:0');
$name = stream_socket_get_name($server, false);
echo (string) substr($name, strrpos($name, ':') + 1), "\n";
fflush(STDOUT);

$connection = @stream_socket_accept($server, 20);
if($connection)
{
	$payload = "\xff".pack('v', 1130).$argv[1];
	fwrite($connection, substr(pack('V', strlen($payload)), 0, 3)."\x00".$payload);
	usleep(200000);
	fclose($connection);
}
