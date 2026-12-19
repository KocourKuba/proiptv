<?php
/**
 * The MIT License (MIT)
 *
 * @Author: sharky72 (https://github.com/KocourKuba)
 * Original code from DUNE HD
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software and associated documentation files (the "Software"), to
 * deal in the Software without restriction, including without limitation the
 * rights to use, copy, modify, merge, publish, distribute, sublicense
 * of the Software, and to permit persons to whom the Software is
 * furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included
 * in all copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL
 * THE AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING
 * FROM, OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER
 * DEALINGS IN THE SOFTWARE.
 */

require_once 'lib/user_input_handler.php';
require_once 'lib/user_input_handler_registry.php';

/**
 * Asks the one-time code of a media library that is authorized by a code (TeamPlay), exchanges it for the tokens
 * and runs the action the library was opened with. It is not a screen: the dialog is shown over any screen that
 * opens a media library, so the handler is registered for the whole plugin.
 */
class Starnet_Vod_Auth_Dialog implements User_Input_Handler
{
    const ID = 'vod_auth_dialog';

    const ACTION_APPLY_CODE = 'apply_code';
    const ACTION_SHOW_DIALOG = 'show_dialog';
    const ACTION_OPEN_LIBRARY = 'open_library';

    const CONTROL_CODE = 'code';

    const PARAM_POST_ACTION = 'post_action';
    const PARAM_CAPTION = 'caption';
    const PARAM_FROM_DIALOG = 'from_dialog';
    const PARAM_CLOSE_DIALOG = 'close_dialog';

    /**
     * @var Default_Dune_Plugin
     */
    protected $plugin;

    /**
     * @param Default_Dune_Plugin $plugin
     */
    public function __construct($plugin)
    {
        $this->plugin = $plugin;
    }

    /**
     * @inheritDoc
     */
    public function get_handler_id()
    {
        return static::ID . '_handler';
    }

    /**
     * The dialog asking the one-time code of the media library of the playlist
     *
     * @param string $playlist_id
     * @param array|null $post_action run when the code is accepted
     * @param string $error shown above the code field: why the code is asked again
     * @return array
     */
    public static function make_action($playlist_id, $post_action = null, $error = '')
    {
        $handler = User_Input_Handler_Registry::get_instance()->get_registered_handler(static::ID);
        if (is_null($handler)) {
            hd_debug_print('auth dialog handler is not registered');
            return Action_Factory::show_title_dialog(TR::t('err_load_vod'), TR::t('vod_auth_required'));
        }

        $params = array(PARAM_PLAYLIST_ID => $playlist_id);
        if (!empty($post_action)) {
            // the params of a gui action are strings: the action is kept as json
            $params[self::PARAM_POST_ACTION] = base64_encode(json_encode($post_action));
        }

        $defs = array();
        Control_Factory::add_vgap($defs, 20);
        if (!empty($error)) {
            Control_Factory::add_multiline_label($defs, TR::t('error'), $error, 3);
            Control_Factory::add_vgap($defs, 20);
        }

        Control_Factory::add_multiline_label($defs, '', TR::t('vod_auth_code_hint'), 3);
        Control_Factory::add_vgap($defs, 20);
        // digits from the remote like the PIN dialog: the on-screen keyboard opened at once covered the buttons
        Control_Factory::add_text_field($defs, $handler, self::CONTROL_CODE, TR::t('vod_auth_code'),
            '', true, false, false, true, 300);
        Control_Factory::add_vgap($defs, 50);

        Control_Factory::add_close_dialog_and_apply_button($defs, $handler, self::ACTION_APPLY_CODE, TR::t('ok'), $params);
        Control_Factory::add_cancel_button($defs);
        Control_Factory::add_vgap($defs, 10);

        return Action_Factory::show_dialog($defs, TR::t('vod_auth_title'));
    }

    /**
     * The action opening the media library of the playlist again, run when the code is accepted
     *
     * @param string $playlist_id
     * @param string $caption
     * @param bool $from_dialog see Starnet_Vod_Libraries_Screen::make_open_library_action()
     * @param bool $close_dialog the media libraries dialog is still open under the code dialog: it is closed first
     * @return array
     */
    public static function make_open_library_post_action($playlist_id, $caption, $from_dialog, $close_dialog)
    {
        $handler = User_Input_Handler_Registry::get_instance()->get_registered_handler(static::ID);
        if (is_null($handler)) {
            return null;
        }

        return User_Input_Handler_Registry::create_action($handler, self::ACTION_OPEN_LIBRARY, null, array(
            PARAM_PLAYLIST_ID => $playlist_id,
            self::PARAM_CAPTION => (string)$caption,
            self::PARAM_FROM_DIALOG => $from_dialog ? 1 : 0,
            self::PARAM_CLOSE_DIALOG => $close_dialog ? 1 : 0,
        ));
    }

    /**
     * @inheritDoc
     */
    public function handle_user_input(&$user_input, &$plugin_cookies)
    {
        hd_debug_print(null, true);

        $playlist_id = (string)safe_get_value($user_input, PARAM_PLAYLIST_ID, '');
        $post_action = null;
        $encoded = (string)safe_get_value($user_input, self::PARAM_POST_ACTION, '');
        if ($encoded !== '') {
            $post_action = json_decode(base64_decode($encoded), true);
            if (!is_array($post_action)) {
                $post_action = null;
            }
        }

        switch ($user_input->control_id) {
            case self::ACTION_APPLY_CODE:
                return $this->apply_code($playlist_id, (string)safe_get_value($user_input, self::CONTROL_CODE, ''), $post_action);

            case self::ACTION_SHOW_DIALOG:
                return self::make_action($playlist_id, $post_action);

            case self::ACTION_OPEN_LIBRARY:
                $this->plugin->init_plugin();
                $action = Starnet_Vod_Libraries_Screen::make_open_library_action($this->plugin, $playlist_id,
                    (string)safe_get_value($user_input, self::PARAM_CAPTION, ''),
                    (bool)safe_get_value($user_input, self::PARAM_FROM_DIALOG, 0));
                if (safe_get_value($user_input, self::PARAM_CLOSE_DIALOG, 0)
                    && safe_get_value($action, GuiAction::handler_string_id) === PLUGIN_OPEN_FOLDER_ACTION_ID) {
                    return Action_Factory::close_dialog_and_run($action);
                }

                return $action;

            default:
                break;
        }

        return null;
    }

    /**
     * The code is exchanged for the tokens of the media library of the playlist
     *
     * @param string $playlist_id
     * @param string $code
     * @param array|null $post_action
     * @return array
     */
    protected function apply_code($playlist_id, $code, $post_action)
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== 6) {
            return self::make_action($playlist_id, $post_action, TR::load('vod_auth_code_invalid'));
        }

        $this->plugin->init_plugin();
        if (empty($playlist_id) || !$this->plugin->select_vod_playlist($playlist_id)
            || !method_exists($this->plugin->vod, 'exchange_code')) {
            return Action_Factory::show_title_dialog(TR::t('err_load_vod'), TR::t('err_vod_not_available'));
        }

        $error = '';
        if (!$this->plugin->vod->exchange_code($code, $error)) {
            return self::make_action($playlist_id, $post_action, $error);
        }

        if (!empty($post_action)) {
            return $post_action;
        }

        return Action_Factory::show_title_dialog(TR::t('vod_auth_title'), TR::t('vod_auth_success'));
    }
}
