<?php
/**
 * Header and footer code: one hook per box that holds code.
 *
 * @package WP_Edits_By_Tuonetti
 */

use Tuonetti\WPEdits\Modules\HeaderFooterCode\Code;

return static function ( array $settings ): void {
	$skip = ! empty( $settings['skip_admins'] );
	foreach ( Code::PLACES as $key => $place ) {
		$code = is_string( $settings[ $key ] ?? null ) ? $settings[ $key ] : '';
		if ( '' === trim( $code ) ) {
			continue;
		}
		add_action(
			$place[0],
			static function () use ( $code, $skip ) {
				Code::print( $code, $skip );
			},
			$place[1]
		);
	}
};
