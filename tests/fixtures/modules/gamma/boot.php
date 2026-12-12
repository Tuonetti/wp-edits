<?php
return static function ( array $settings ): void {
	$GLOBALS['wpe_fixture_boots'][] = array( 'gamma', $settings );
};
