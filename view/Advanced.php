<?php defined('ABSPATH') || die('Cheating uh?');
if ( ! isset($view)) {
    return;
} ?>

<noscript>
    <style>#hmwp_wrap .tab-panel:not(.tab-panel-first) {
            display: block
        }</style>
</noscript>
<div id="hmwp_wrap" class="d-flex flex-row p-0 my-3">
    <?php
    $view->getAdminTabs( HMWP_Classes_Tools::getValue( 'page' ) );

    $current_tab = HMWP_Classes_Tools::getValue( 'tab' );
    $subtabs = HMWP_Classes_ObjController::getClass( 'HMWP_Models_Menu' )->getSubMenu( HMWP_Classes_Tools::getValue( 'page' ) );
    $tabs = array_column( $subtabs, 'tab' );

    if ( ! $current_tab || ( ! empty( $tabs ) && ! in_array( $current_tab, $tabs, true ) ) ) {
        $current_tab = reset( $tabs );
    }
    ?>
    <div class="hmwp_row d-flex flex-row p-0 m-0">
        <div class="hmwp_col flex-grow-1 p-0 pr-2 mr-2 mb-3">
            <form method="POST">
                <?php wp_nonce_field('hmwp_advsettings', 'hmwp_nonce') ?>
                <input type="hidden" name="action" value="hmwp_advsettings"/>

                <?php do_action('hmwp_advanced_form_beginning') ?>

                <div id="rollback" style="<?php echo ( $current_tab === 'rollback' ? '' : 'display:none;' ); ?>" class="col-sm-12 p-0 m-0 tab-panel tab-panel-first">
                    <div class="card col-sm-12 p-0 m-0">
                        <h3 class="card-title hmwp_header p-2 m-0">
                            <?php echo esc_html__('Rollback Settings', 'hide-my-wp'); ?>
                            <a href="<?php echo esc_url( HMWP_Classes_Tools::getOption('hmwp_plugin_website') . '/kb/rollback-settings/' ) ?>" target="_blank" class="d-inline-block float-right mr-2" style="color: white"><i class="dashicons dashicons-editor-help"></i></a>
                        </h3>
                        <div class="card-body">
                            <div class="col-sm-12 row py-3 mx-0 my-3">
                                <div class="col-sm-4 p-0 font-weight-bold">
                                    <?php echo esc_html__('Custom Safe URL Param', 'hide-my-wp'); ?>:
                                    <div class="small text-black-50"><?php echo esc_html__("Add a hard-to-guess parameter (max 32 characters).", 'hide-my-wp'); ?></div>
                                </div>
                                <div class="col-sm-8 p-0 input-group">
                                    <input type="text" class="form-control " name="hmwp_disable_name" value="<?php echo esc_attr(HMWP_Classes_Tools::getOption('hmwp_disable_name')) ?>" placeholder="<?php echo esc_attr(HMWP_Classes_Tools::getOption('hmwp_disable_name')) ?>"/>
                                    <a href="<?php echo esc_url( HMWP_Classes_Tools::getOption('hmwp_plugin_website') . '/kb/rollback-settings/#ghost-customize-safe-url' ) ?>" target="_blank" class="position-absolute float-right" style="right: 7px;top: 20%;"><i class="dashicons dashicons-editor-help"></i></a>
                                </div>
                                <div class="col-sm-12 py-3">
                                    <div class="small text-black-50 text-center my-2"><?php echo esc_html__("The Safe URL will deactivate all the custom paths. Use it only if you can't login.", 'hide-my-wp'); ?></div>
                                </div>
                                <div class="col-sm-12 p-3 m-0 mt-1 bg-warning"><?php echo '<strong>'.esc_html__("Safe URL:", 'hide-my-wp' ) . '</strong>' . ' <a href="' . esc_url( site_url() . "/wp-login.php?" . HMWP_Classes_Tools::getOption( 'hmwp_disable_name' ) ) . '" target="_blank">' . esc_url( site_url() . "/wp-login.php?" . HMWP_Classes_Tools::getOption( 'hmwp_disable_name' )  ) . '</a>' ?></div>

                            </div>
                            <div class="col-sm-12 row mb-1 ml-1 p-2">
                                <div class="checker col-sm-12 row my-2 py-1">
                                    <div class="col-sm-12 p-0 switch switch-sm">
                                        <input type="hidden" name="prevent_slow_loading" value="0"/>
                                        <input type="checkbox" id="prevent_slow_loading" name="prevent_slow_loading" class="switch" <?php echo(HMWP_Classes_Tools::getOption('prevent_slow_loading') ? 'checked="checked"' : '') ?> value="1"/>
                                        <label for="prevent_slow_loading"><?php echo esc_html__('Prevent Broken Website Layout', 'hide-my-wp'); ?>
                                            <a href="<?php echo esc_url( HMWP_Classes_Tools::getOption('hmwp_plugin_website') . '/kb/rollback-settings/#ghost-prevent-broken-layout' ) ?>" target="_blank" class="d-inline ml-1"><i class="dashicons dashicons-editor-help d-inline"></i></a>
                                        </label>
                                        <div class="text-black-50 ml-5"><?php echo esc_html__("If the rewrite rules are not loading correctly in the config file, do not load the plugin and do not change the paths.", 'hide-my-wp'); ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="notifications" style="<?php echo ( $current_tab === 'notifications' ? '' : 'display:none;' ); ?>" class="col-sm-12 p-0 m-0 tab-panel">
                    <div class="card col-sm-12 p-0 m-0">
                        <h3 class="card-title hmwp_header p-2 m-0">
                            <?php echo esc_html__('Notifications', 'hide-my-wp'); ?>
                        </h3>
                        <div class="card-body">
                            <div class="col-sm-12 row mb-1 ml-1 p-2">
                                <div class="checker col-sm-12 row my-2 py-1">
                                    <div class="col-sm-12 p-0 switch switch-sm">
                                        <input type="hidden" name="hmwp_weekly_digest" value="0"/>
                                        <input type="checkbox" id="hmwp_weekly_digest" name="hmwp_weekly_digest" class="switch" <?php echo(HMWP_Classes_Tools::getOption('hmwp_weekly_digest') ? 'checked="checked"' : '') ?> value="1"/>
                                        <label for="hmwp_weekly_digest"><?php echo esc_html__('Weekly Email Summary', 'hide-my-wp'); ?></label>
                                        <div class="text-black-50 ml-5"><?php echo esc_html__("Email the site administrator a weekly summary of blocked threats, logins and blocked IP addresses.", 'hide-my-wp'); ?></div>
                                    </div>
                                </div>
                                <div class="checker col-sm-12 row my-2 py-1">
                                    <div class="col-sm-12 p-0 switch switch-sm">
                                        <input type="hidden" name="hmwp_rules_alert" value="0"/>
                                        <input type="checkbox" id="hmwp_rules_alert" name="hmwp_rules_alert" class="switch" <?php echo(HMWP_Classes_Tools::getOption('hmwp_rules_alert') ? 'checked="checked"' : '') ?> value="1"/>
                                        <label for="hmwp_rules_alert"><?php echo esc_html__('Config File Change Alert', 'hide-my-wp'); ?>
                                            <a href="<?php echo esc_url( HMWP_Classes_Tools::getOption('hmwp_plugin_website') . '/kb/alerts-and-dashboard-widget/#ghost-config-file-alert' ) ?>" target="_blank" class="d-inline ml-1"><i class="dashicons dashicons-editor-help d-inline"></i></a>
                                        </label>
                                        <div class="text-black-50 ml-5"><?php echo esc_html__("Email the site administrator when another plugin removes or changes the WP Ghost rules in the config file.", 'hide-my-wp'); ?></div>
                                    </div>
                                </div>
                                <div class="col-sm-12 row py-2 mx-0">
                                    <div class="col-sm-3 p-1">
                                        <div class="font-weight-bold"><?php echo esc_html__('Send Notifications To', 'hide-my-wp'); ?>:</div>
                                    </div>
                                    <div class="col-sm-9 p-0 input-group mb-1">
                                        <input type="email" name="hmwp_notification_email" class="form-control" value="<?php echo esc_attr(HMWP_Classes_Tools::getOption('hmwp_notification_email')) ?>" placeholder="<?php echo esc_attr(get_option('admin_email')) ?>"/>
                                        <div class="text-black-50 col-sm-12 p-0 mt-1"><?php echo esc_html__("Send the notifications to this email address. Leave empty to use the site admin email.", 'hide-my-wp'); ?></div>
                                    </div>
                                </div>
                                <?php if ( ! is_multisite() ) { ?>
                                <div class="col-sm-12 row py-2 mx-0">
                                    <div class="col-sm-3 p-1">
                                        <div class="font-weight-bold"><?php echo esc_html__('Show Dashboard Widget To', 'hide-my-wp'); ?>:</div>
                                    </div>
                                    <div class="col-sm-9 p-0 input-group mb-1">
                                        <input type="hidden" name="hmwp_widget_roles[]" value=""/>
                                        <select multiple name="hmwp_widget_roles[]" class="selectpicker form-control">
                                            <?php
                                            $hmwp_widget_roles = (array) HMWP_Classes_Tools::getOption( 'hmwp_widget_roles' );
                                            foreach ( wp_roles()->get_names() as $hmwp_role => $hmwp_role_name ) {
                                                $hmwp_role_object = get_role( $hmwp_role );
                                                // Administrators always see the full widget
                                                if ( $hmwp_role_object && $hmwp_role_object->has_cap( 'manage_options' ) ) {
                                                    continue;
                                                }
                                                echo '<option value="' . esc_attr( $hmwp_role ) . '" ' . ( in_array( (string) $hmwp_role, $hmwp_widget_roles, true ) ? 'selected="selected"' : '' ) . '>' . esc_html( translate_user_role( $hmwp_role_name ) ) . '</option>';
                                            } ?>
                                        </select>
                                        <a href="<?php echo esc_url( HMWP_Classes_Tools::getOption('hmwp_plugin_website') . '/kb/alerts-and-dashboard-widget/#ghost-dashboard-widget-roles' ) ?>" target="_blank" class="d-inline-block m-2"><i class="dashicons dashicons-editor-help d-inline"></i></a>
                                        <div class="text-black-50 col-sm-12 p-0 mt-1"><?php echo esc_html__("These roles see the security score and the blocked threats on their WordPress dashboard. They can't open or change any setting.", 'hide-my-wp'); ?></div>
                                    </div>
                                </div>
                                <?php } ?>
                                <div class="col-sm-12 py-2 px-2 text-danger">
                                    <?php /* translators: 1: Opening <a> tag to Easy WP SMTP plugin page, 2: Closing </a> tag. */
                                    echo wp_kses_post( sprintf( __( 'Guarantee email delivery using the complimentary email plugin like %1$sEasy WP SMTP%2$s', 'hide-my-wp' ), '<a href="' . esc_url( 'https://wordpress.org/plugins/easy-wp-smtp/' ) . '" target="_blank">', '</a>' ) ); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="compatibility" style="<?php echo ( $current_tab === 'compatibility' ? '' : 'display:none;' ); ?>" class="col-sm-12 p-0 m-0 tab-panel">
                    <div class="card col-sm-12 p-0 m-0">
                        <h3 class="card-title hmwp_header p-2 m-0">
                            <?php echo esc_html__('Compatibility Settings', 'hide-my-wp'); ?>
                        </h3>
                        <div class="card-body">

                            <div class="col-sm-12 row py-3 mx-0 my-3">
                                <div class="col-sm-3 p-1">
                                    <div class="font-weight-bold"><?php echo esc_html__('Server Type', 'hide-my-wp'); ?>:
                                    </div>
                                </div>
                                <div class="col-sm-9 p-0 input-group mb-1">
                                    <select name="hmwp_server_type" class="selectpicker form-control ">
                                        <option value="auto" <?php selected('auto', HMWP_Classes_Tools::getOption('hmwp_server_type')) ?>><?php echo esc_html__("Autodetect",  'hide-my-wp') ?></option>
                                        <option value="apache" <?php selected('apache', HMWP_Classes_Tools::getOption('hmwp_server_type')) ?>><?php echo esc_html__("Apache", 'hide-my-wp') ?></option>
                                        <option value="iis" <?php selected('iis', HMWP_Classes_Tools::getOption('hmwp_server_type')) ?>><?php echo esc_html__("IIS Windows", 'hide-my-wp') ?></option>
                                        <option value="nginx" <?php selected('nginx', HMWP_Classes_Tools::getOption('hmwp_server_type')) ?>><?php echo esc_html__("Nginx", 'hide-my-wp') ?></option>
                                        <option value="litespeed" <?php selected('litespeed', HMWP_Classes_Tools::getOption('hmwp_server_type')) ?>><?php echo esc_html__("LiteSpeed", 'hide-my-wp') ?></option>
                                        <option value="caddy" <?php selected('caddy', HMWP_Classes_Tools::getOption('hmwp_server_type')) ?>><?php echo esc_html__("Caddy", 'hide-my-wp') ?></option>
                                        <option value="lighttpd" <?php selected('lighttpd', HMWP_Classes_Tools::getOption('hmwp_server_type')) ?>><?php echo esc_html__("Lighttpd", 'hide-my-wp') ?></option>
                                        <option value="siteground" <?php selected('siteground', HMWP_Classes_Tools::getOption('hmwp_server_type')) ?>><?php echo esc_html__("SiteGround", 'hide-my-wp') ?></option>
                                        <option value="cloudpanel" <?php selected('cloudpanel', HMWP_Classes_Tools::getOption('hmwp_server_type')) ?> ><?php echo esc_html__("Cloud Panel", 'hide-my-wp') ?></option>
                                        <option value="flywheel" <?php selected('flywheel', HMWP_Classes_Tools::getOption('hmwp_server_type')) ?> ><?php echo esc_html__("Flywheel", 'hide-my-wp') ?></option>
                                        <option value="local" <?php selected('local', HMWP_Classes_Tools::getOption('hmwp_server_type')) ?> ><?php echo esc_html__("Local by Flywheel", 'hide-my-wp') ?></option>
                                        <option value="inmotion" <?php selected('inmotion', HMWP_Classes_Tools::getOption('hmwp_server_type')) ?> ><?php echo esc_html__("Inmotion", 'hide-my-wp') ?></option>
                                        <option value="wpengine" <?php selected('wpengine', HMWP_Classes_Tools::getOption('hmwp_server_type')) ?> ><?php echo esc_html__("WP Engine", 'hide-my-wp') ?></option>
                                        <option value="bitnami" <?php selected('bitnami', HMWP_Classes_Tools::getOption('hmwp_server_type')) ?> ><?php echo esc_html__("AWS Bitnami", 'hide-my-wp') ?></option>
                                        <option value="godaddy" <?php selected('godaddy', HMWP_Classes_Tools::getOption('hmwp_server_type')) ?> ><?php echo esc_html__("Godaddy", 'hide-my-wp') ?></option>
                                    </select>
                                    <a href="<?php echo esc_url( HMWP_Classes_Tools::getOption('hmwp_plugin_website') . '/kb/hosting-and-server-types/' ) ?>" target="_blank" class="d-inline-block m-2" style="right: 7px;top: 20%;"><i class="dashicons dashicons-editor-help d-inline"></i></a>

                                    <div class="col-sm-12 p-1 text-left">
                                        <div class="text-black-50 small"><?php echo esc_html__('Choose the type of server you are using to get the most suitable configuration for your server.', 'hide-my-wp'); ?></div>
                                        <div class="text-danger"><?php echo esc_html__('Only change this option if the plugin fails to identify the server type correctly.', 'hide-my-wp'); ?></div>
                                        <?php if ( $hmwp_server_name = HMWP_Classes_Tools::getServerName() ) { ?>
                                            <div class="text-black-50 small"><?php /* translators: 1: Detected server name. */ echo wp_kses_post( sprintf( __( 'Detected server: %1$s', 'hide-my-wp' ), '<strong>' . esc_html( $hmwp_server_name ) . '</strong>' ) ); ?></div>
                                        <?php } ?>
                                    </div>
                                </div>

                            </div>

                            <div class="col-sm-12 row py-3 mx-0 my-3">
                                <div class="col-sm-3 p-1">
                                    <div class="font-weight-bold"><?php echo esc_html__('Plugin Loading Hook', 'hide-my-wp'); ?>: </div>
                                </div>
                                <div class="col-sm-9 p-0 input-group mb-1">
                                    <select multiple name="hmwp_loading_hook[]" class="selectpicker form-control">
                                        <option value="first" <?php echo((in_array('first', HMWP_Classes_Tools::getOption('hmwp_loading_hook')) || HMWP_Classes_Tools::getOption('hmwp_firstload')) ? 'selected="select"' : '') ?>><?php echo esc_html__("Must Use Plugin Loading", 'hide-my-wp') ?></option>
                                        <option value="priority" <?php echo((in_array('priority', HMWP_Classes_Tools::getOption('hmwp_loading_hook')) || HMWP_Classes_Tools::getOption('hmwp_priorityload')) ? 'selected="select"' : '') ?>><?php echo esc_html__("Priority Loading", 'hide-my-wp') ?></option>
                                        <option value="normal" <?php echo((in_array('normal', HMWP_Classes_Tools::getOption('hmwp_loading_hook')) || ( ! HMWP_Classes_Tools::getOption('hmwp_laterload') && ! HMWP_Classes_Tools::getOption('hmwp_priorityload'))) ? 'selected="select"' : '') ?>><?php echo esc_html__("Normal Loading", 'hide-my-wp') ?> (<?php echo esc_html__("recommended", 'hide-my-wp'); ?>)</option>
                                        <option value="late" <?php echo((in_array('late', HMWP_Classes_Tools::getOption('hmwp_loading_hook')) || HMWP_Classes_Tools::getOption('hmwp_laterload')) ? 'selected="select"' : '') ?>><?php echo esc_html__("Late Loading", 'hide-my-wp') ?></option>
                                    </select>
                                    <a href="<?php echo esc_url( HMWP_Classes_Tools::getOption('hmwp_plugin_website') . '/kb/plugin-loading-hook/' ) ?>" target="_blank" class="d-inline-block m-2" style="right: 7px;top: 20%;"><i class="dashicons dashicons-editor-help d-inline"></i></a>

                                    <div class="col-sm-12 p-0 m-0 ">
                                        <div class="text-black-50 small mt-2">
                                            <strong><?php echo esc_html__("Must Use Plugin Loading", 'hide-my-wp') ?></strong> - <?php echo esc_html__('Load the plugin as a Must Use plugin.', 'hide-my-wp'); ?>
                                            <br><?php echo esc_html__('Compatibility with Manage WP plugin', 'hide-my-wp'); ?>. <?php echo esc_html__('Compatibility with Token Based Login plugins', 'hide-my-wp'); ?>.
                                        </div>
                                        <div class="text-black-50 small mt-2">
                                            <strong><?php echo esc_html__("Priority Loading", 'hide-my-wp') ?></strong> - <?php echo esc_html__('Load before all plugins are loaded. On "plugins_loaded" hook.', 'hide-my-wp'); ?>
                                        </div>
                                        <div class="text-black-50 small mt-2">
                                            <strong><?php echo esc_html__("Normal Loading", 'hide-my-wp') ?></strong> - <?php echo esc_html__('Load when the plugins are initialized. On "init" hook.', 'hide-my-wp'); ?>
                                        </div>
                                        <div class="text-black-50 small mt-2">
                                            <strong><?php echo esc_html__("Late Loading", 'hide-my-wp') ?></strong> - <?php echo esc_html__('Load after all plugins are loaded. On "template_redirects" hook.', 'hide-my-wp'); ?>
                                        </div>
                                        <div class="text-black-50 mt-2 small"><?php echo esc_html__('(multiple options are available)', 'hide-my-wp'); ?></div>
                                    </div>
                                </div>

                            </div>

                            <div class="col-sm-12 row mb-1 ml-1 p-2">
                                <div class="checker col-sm-12 row my-2 py-1">
                                    <div class="col-sm-12 p-0 switch switch-sm">
                                        <input type="hidden" name="hmwp_remove_third_hooks" value="0"/>
                                        <input type="checkbox" id="hmwp_remove_third_hooks" name="hmwp_remove_third_hooks" class="switch" <?php echo(HMWP_Classes_Tools::getOption('hmwp_remove_third_hooks') ? 'checked="checked"' : '') ?> value="1"/>
                                        <label for="hmwp_remove_third_hooks"><?php echo esc_html__('Clean Login Page', 'hide-my-wp'); ?>
                                            <a href="<?php echo esc_url( HMWP_Classes_Tools::getOption('hmwp_plugin_website') . '/kb/clean-login/' ) ?>" target="_blank" class="d-inline ml-1"><i class="dashicons dashicons-editor-help d-inline"></i></a>
                                        </label>
                                        <div class="text-black-50 ml-5"><?php echo esc_html__('Cancel the login hooks from other plugins and themes to prevent unwanted login redirects.', 'hide-my-wp'); ?></div>
                                        <div class="text-black-50 ml-5"><?php echo esc_html__('(useful when the theme is adding wrong admin redirects or infinite redirects)', 'hide-my-wp'); ?></div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-sm-12 row mb-1 ml-1 p-2">
                                <div class="checker col-sm-12 row my-2 py-1">
                                    <div class="col-sm-12 p-0 switch switch-sm">
                                        <input type="hidden" name="hmwp_locale" value="0"/>
                                        <input type="checkbox" id="hmwp_locale" name="hmwp_locale" class="switch" <?php echo(HMWP_Classes_Tools::getOption('hmwp_locale') ? 'checked="checked"' : '') ?> value="1"/>
                                        <label for="hmwp_locale"><?php echo esc_html__('Built-in Plugin Translations', 'hide-my-wp'); ?></label>
                                        <div class="text-black-50 ml-5"><?php echo esc_html__('Load translations from the plugin’s languages folder before checking the global wp-content/languages directory.', 'hide-my-wp'); ?></div>
                                    </div>
                                </div>
                            </div>

                            <?php if (HMWP_Classes_Tools::isApache() || HMWP_Classes_Tools::isLitespeed()) { ?>
                                <div class="col-sm-12 row mb-1 ml-1 p-2">
                                    <div class="checker col-sm-12 row my-2 py-1">
                                        <div class="col-sm-12 p-0 switch switch-sm">
                                            <input type="hidden" name="hmwp_rewrites_in_wp_rules" value="0"/>
                                            <input type="checkbox" id="hmwp_rewrites_in_wp_rules" name="hmwp_rewrites_in_wp_rules" class="switch" <?php echo(HMWP_Classes_Tools::getOption('hmwp_rewrites_in_wp_rules') ? 'checked="checked"' : '') ?> value="1"/>
                                            <label for="hmwp_rewrites_in_wp_rules"><?php echo esc_html__('Add Rewrites in WordPress Rules Section', 'hide-my-wp'); ?>
                                                <a href="<?php echo esc_url( HMWP_Classes_Tools::getOption('hmwp_plugin_website') . '/kb/rewrites-rules-location/' ) ?>" target="_blank" class="d-inline ml-1"><i class="dashicons dashicons-editor-help d-inline"></i></a>
                                                <span class="text-black-50 small">(<?php echo esc_html__("recommended", 'hide-my-wp'); ?>)</span>
                                            </label>
                                            <div class="text-black-50 ml-5"><?php echo esc_html__("This option will add rewrite rules to the .htaccess file in the WordPress rewrite rules area between the comments # BEGIN WordPress and # END WordPress.", 'hide-my-wp'); ?></div>
                                            <div class="text-black-50 ml-5 mt-2"><?php echo esc_html__("Some plugins may remove custom rewrite rules from the .htaccess file, especially if it's writable, which can affect the functionality of custom paths.", 'hide-my-wp'); ?></div>
                                        </div>
                                    </div>
                                </div>
                            <?php } ?>

                        </div>
                    </div>
                </div>

                <?php do_action('hmwp_advanced_form_end') ?>

                 <div class="col-sm-12 m-0 p-2 card-footer save-button text-center">
                    <button type="submit" class="btn rounded-0 btn-success px-5 mr-5 save"><?php echo esc_html__('Save', 'hide-my-wp'); ?></button>
                </div>
            </form>

        </div>
        <div class="hmwp_col hmwp_col_side p-0 pr-2 mr-2">
            <?php $view->show('blocks/ChangeCacheFiles'); ?>
            <?php $view->show('blocks/SecurityCheck'); ?>
            <?php $view->show('blocks/MalwareScan'); ?>
        </div>
    </div>
