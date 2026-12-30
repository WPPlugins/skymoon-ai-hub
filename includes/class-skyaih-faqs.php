<?php
defined( 'ABSPATH' ) || exit;

class SKYAIH_FAQs {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		register_post_type( 'skyaih_faq', array(
			'labels'       => array(
				'name'          => __( 'FAQs', 'skymoon-ai-hub' ),
				'singular_name' => __( 'FAQ', 'skymoon-ai-hub' ),
				'add_new_item'  => __( 'Add FAQ: question as title, answer below', 'skymoon-ai-hub' ),
				'edit_item'     => __( 'Edit FAQ', 'skymoon-ai-hub' ),
			),
			'public'       => false,
			'show_ui'      => true,
			'show_in_menu' => 'skymoon-ai-hub',
			'supports'     => array( 'title', 'editor' ),
		) );
	}
}
