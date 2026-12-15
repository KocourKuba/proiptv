<?php
///////////////////////////////////////////////////////////////////////////

require_once 'tr.php';
require_once 'action_factory.php';
require_once 'dune_exception.php';
require_once 'dune_stb_api.php';

///////////////////////////////////////////////////////////////////////////

class Default_Dune_Plugin_Fw extends DunePluginFw
{
    public static $plugin_class_name;

    ///////////////////////////////////////////////////////////////////////

    /**
     * @param string $call_ctx_json
     * @return false|string
     * @throws Exception
     */
    public function call_plugin($call_ctx_json)
    {
        return json_encode($this->call_plugin_impl(json_decode($call_ctx_json)));
    }

    /**
     * @param object $call_ctx
     * @return array
     * @throws Exception
     */
    protected function call_plugin_impl($call_ctx)
    {
        static $plugin;

        if (is_null($plugin)) {
            try {
                hd_print('Instantiating plugin...');
                $plugin = $this->create_plugin($call_ctx->plugin_cookies);
                hd_debug_print('Plugin instance created.');
            } catch (Exception $ex) {
                hd_debug_print('Error: can not instantiate plugin');
                print_backtrace_exception($ex);

                return array(
                    PluginOutputData::has_data => false,
                    PluginOutputData::plugin_cookies => $call_ctx->plugin_cookies,
                    PluginOutputData::is_error => true,
                    PluginOutputData::error_action =>
                        Action_Factory::show_error(
                            true,
                            'System error',
                            array(
                                'Can not create PHP plugin instance.',
                                'Call the PHP plugin vendor.'
                            )
                        )
                );
            }
        }

        try {
            $out_data = $this->invoke_operation($plugin, $call_ctx);
        } catch (Dune_Exception $e) {
            hd_debug_print('Error: DuneException caught: ' . $e->getMessage());
            print_backtrace_exception($e);
            return array(
                PluginOutputData::has_data => false,
                PluginOutputData::plugin_cookies => $call_ctx->plugin_cookies,
                PluginOutputData::is_error => true,
                PluginOutputData::error_action => $e->get_error_action()
            );
        } catch (Exception $ex) {
            print_backtrace_exception($ex);

            return array(
                PluginOutputData::has_data => false,
                PluginOutputData::plugin_cookies => $call_ctx->plugin_cookies,
                PluginOutputData::is_error => true,
                PluginOutputData::error_action =>
                    Action_Factory::show_error(
                        true,
                        'System error',
                        array(
                            'Unhandled PHP plugin error.',
                            'Call the PHP plugin vendor.'
                        )
                    )
            );
        }

        // Note: change_tv_favorites() may return NULL even if it's completed
        // successfully.

        $plugin_output_data = array(
            PluginOutputData::has_data => !is_null($out_data),
            PluginOutputData::plugin_cookies => $call_ctx->plugin_cookies,
            PluginOutputData::is_error => false,
            PluginOutputData::error_action => null
        );

        if ($plugin_output_data[PluginOutputData::has_data]) {
            $plugin_output_data[PluginOutputData::data_type] = $this->get_out_type_code($call_ctx->op_type_code);
            $plugin_output_data[PluginOutputData::data] = $out_data;
        }

        return $plugin_output_data;
    }

    /**
     * @param object $plugin_cookies
     * @return object
     */
    public function create_plugin($plugin_cookies)
    {
        return new self::$plugin_class_name($plugin_cookies);
    }
}

///////////////////////////////////////////////////////////////////////////

/**
 * @param int $error_type
 * @param string $message
 * @param string $file
 * @param int $line
 * @return bool
 */
function plugin_error_handler($error_type, $message, $file, $line)
{
    // error_get_last() is not filled for an error taken by the handler
    get_last_php_error(array('type' => $error_type, 'message' => $message, 'file' => $file, 'line' => $line));

    // suppressed with @ (error_reporting() is 0 there on php 5.3): no log, no backtrace
    if (error_reporting() === 0) {
        return true;
    }

    hd_print("Error intercepted at $file on line $line");
    print_backtrace();
    hd_error_handler($error_type, $message, $file, $line);
    return true;
}

set_error_handler('plugin_error_handler');
DunePluginFw::$instance = new Default_Dune_Plugin_Fw();
