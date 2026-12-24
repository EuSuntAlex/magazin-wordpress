<?php
// Router pentru serverul PHP local: fisierele se servesc direct, restul merge in WordPress.
$cale = urldecode( parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) );
$fisier = $_SERVER['DOCUMENT_ROOT'] . $cale;
if ( $cale !== '/' && is_file( $fisier ) ) { return false; }
if ( is_dir( $fisier ) && is_file( rtrim( $fisier, '/' ) . '/index.php' ) && $cale !== '/' ) {
	if ( substr( $cale, -1 ) !== '/' ) { header( 'Location: ' . $cale . '/' ); exit; }
	$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = rtrim( $cale, '/' ) . '/index.php';
	$_SERVER['SCRIPT_FILENAME'] = rtrim( $fisier, '/' ) . '/index.php';
	chdir( dirname( $_SERVER['SCRIPT_FILENAME'] ) ); require $_SERVER['SCRIPT_FILENAME']; return true;
}
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $_SERVER['DOCUMENT_ROOT'] . '/index.php';
chdir( $_SERVER['DOCUMENT_ROOT'] ); require 'index.php';
