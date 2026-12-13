<?php
/**
 * Core headless plus the content type manager.
 *
 * Defines post types, fields and relationships from the schema stored in the
 * kit. The museum type is a definition of the site, not of this profile.
 *
 * @package Headless_WP_Kit
 */

return array(
	'name'          => 'Content types',
	'description'   => 'Core headless plus declarative post types, fields and relationships.',
	'features'      => array(
		'preview'         => true,
		'redirects'       => true,
		'audit'           => true,
		'cms_noindex'     => true,
		'blocks'          => true,
		'editorial'       => false,
		'agent_blocks'    => false,
		'content_types'   => true,
		'access_control'  => true,
		'login_hardening' => true,
	),
	'content_model' => array(),
);
