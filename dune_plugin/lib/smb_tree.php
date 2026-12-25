<?php
/**
 * The MIT License (MIT)
 *
 * @Author: Andrii Kopyniak
 * Modification and improvements: sharky72 (https://github.com/KocourKuba)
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

require_once 'hd.php';

class smb_tree
{
    const PARAM_FOLDERNAME = 'foldername';
    const PARAM_USER = 'user';
    const PARAM_PASSWORD = 'password';
    const PARAM_IP = 'ip';
    const PARAM_SERVER = 'server';
    const PARAM_DIRECTORY = 'directory';
    const PARAM_ERR = 'err';
    const PARAM_PROTOCOL = 'protocol';

    const PROTOCOL_TCP = 'tcp';
    const PROTOCOL_UDP = 'udp';
    const NETWORK_CONFIG = '/config/network_folders.properties';
    const SMB_AUTH_CONFIG = '/config/smb_auth.properties';
    const NETWORK_MOUNT_LIST = '/tmp/run/network_mount_list.xml';

    // keys of a network share description (smb_tree::make_network_share())
    const SHARE_TYPE = 'type';
    const SHARE_SERVER = 'server';
    const SHARE_DIR = 'dir';
    const SHARE_USER = 'user';
    const SHARE_PROTO = 'proto';
    const SHARE_PATH = 'path';

    private $descriptor_spec;
    private $smb_tree_output = '';
    private $return_value = 0;
    private $no_pass = true;
    private $debug_level = 0;

    /**
     * @return void
     */
    public function __construct()
    {
        $this->descriptor_spec = array
        (
            0 => array('pipe', 'r'),
            1 => array('pipe', 'w'),
            2 => array('pipe', 'w')
        );
    }

    /**
     * Single-quotes a value for the shell. Not escapeshellarg(): on php 5.3 under the C locale it drops
     * non-ascii bytes (php bug #54391), which breaks cyrillic share names and passwords.
     *
     * @param string $value
     * @return string
     */
    protected static function shell_quote($value)
    {
        return "'" . str_replace("'", "'\\''", (string)$value) . "'";
    }

    ///////////////////////////////////////////////////////////////////////
    // smbclient access (Android TV app r25+)

    // smbclient (Samba 4) of the Android TV app, in its native library folder $FS_PREFIX/lib
    const SMBCLIENT_LIB = '/lib/libxxx_smbclient.so';
    // seconds smbclient waits for the server
    const SMBCLIENT_TIMEOUT = 20;

    /**
     * The Android TV app (r25+) can not mount network shares (no root), but has smbclient: the files and
     * folders of smb network folders are kept as smb://server/share/path uris and copied with it.
     * NFS has no client there.
     *
     * @return bool
     */
    public static function is_smbclient_access()
    {
        static $supported = null;
        if ($supported === null) {
            // php adds FS_PREFIX only to its own folders (/tmp, /config, ...), not to /lib
            $supported = is_limited_apk() && is_r25_or_higher() && file_exists(getenv('FS_PREFIX') . self::SMBCLIENT_LIB);
        }

        return $supported;
    }

    /**
     * Network folders can be offered in the file chooser: the firmware mounts them, or smbclient copies the files
     *
     * @return bool
     */
    public static function is_network_chooser_allowed()
    {
        return !is_limited_apk() || self::is_smbclient_access();
    }

    /**
     * Path of a file or folder on a smb share that is accessed with smbclient (smb://server/share/path)
     *
     * @param string $path
     * @return bool
     */
    public static function is_remote_path($path)
    {
        return is_string($path) && strncasecmp($path, 'smb://', 6) === 0 && self::is_smbclient_access();
    }

    /**
     * @param string $uri smb://[user@]server/share[/path]
     * @return array|null (server, share, path in the share without the slashes around it)
     */
    public static function parse_smb_uri($uri)
    {
        if (!preg_match('#^smb://(?:[^@/]*@)?([^/]+)/([^/]+)(?:/(.*))?$#i', $uri, $m)) {
            return null;
        }

        return array($m[1], $m[2], isset($m[3]) ? trim($m[3], '/') : '');
    }

    /**
     * Network url returned by the file chooser as a smb uri for smbclient: network_folder_id://NF001/path
     * becomes smb://server/directory/path, smb://user@server/share/path loses the user.
     *
     * @param string $url
     * @param string $error set when the location can not be used (NFS)
     * @return string|null
     */
    public static function chooser_url_to_smb_uri($url, &$error)
    {
        $error = '';
        if (preg_match('#^network_folder_id://([^/]+)(?:/(.*))?$#', $url, $m)) {
            $rest = isset($m[2]) ? trim($m[2], '/') : '';
            foreach (self::parse_network_config() as $folder) {
                if (safe_get_value($folder, 'id') !== $m[1]) continue;

                if ((int)safe_get_value($folder, PARAM_TYPE, -1) !== 0) {
                    $error = TR::load('err_nfs_not_supported');
                    return null;
                }

                $dir = trim(str_replace('\\', '/', safe_get_value($folder, self::PARAM_DIRECTORY, '')), '/');
                $uri = 'smb://' . safe_get_value($folder, self::PARAM_SERVER, '') . "/$dir";
                return $rest === '' ? $uri : "$uri/$rest";
            }

            hd_debug_print("Unknown network folder $m[1]");
            return null;
        }

        if (preg_match('#^smb://(?:[^@/]*@)?(.+)$#i', $url, $m)) {
            return 'smb://' . rtrim($m[1], '/');
        }

        if (preg_match('#^nfs#i', $url)) {
            $error = TR::load('err_nfs_not_supported');
        }

        return null;
    }

    /**
     * Login of a share for smbclient: the network folder of the share (its directory may be a subfolder of the
     * share), then the logins saved by the firmware file browser
     *
     * @param string $server
     * @param string $share
     * @return array (user, password)
     */
    protected static function find_share_credentials($server, $share)
    {
        foreach (self::parse_network_config() as $folder) {
            if ((int)safe_get_value($folder, PARAM_TYPE, -1) !== 0
                || strcasecmp(safe_get_value($folder, self::PARAM_SERVER, ''), $server) !== 0) continue;

            $dir = explode('/', trim(str_replace('\\', '/', safe_get_value($folder, self::PARAM_DIRECTORY, '')), '/'));
            if (strcasecmp($dir[0], $share) === 0) {
                $user = safe_get_value($folder, self::PARAM_USER, '');
                return array($user === '' ? 'guest' : $user, safe_get_value($folder, self::PARAM_PASSWORD, ''));
            }
        }

        return self::find_smb_credentials($server, $share, '');
    }

    /**
     * Name or local path as a smbclient command argument. smbclient splits the commands at ';' without looking
     * at the quotes, so such names (and names with '"') can not be passed.
     *
     * @param string $name
     * @return string|null
     */
    protected static function smb_arg($name)
    {
        if (strpbrk($name, "\";\r\n") !== false) {
            hd_debug_print("Name can not be passed to smbclient: $name");
            return null;
        }

        return "\"$name\"";
    }

    /**
     * Path for the shell and smbclient: the temp and data folders of the plugin already include FS_PREFIX on
     * Android TV, the php folders such as /tmp or /config do not
     *
     * @param string $path
     * @return string
     */
    protected static function shell_path($path)
    {
        $prefix = (string)getenv('FS_PREFIX');
        if ($prefix === '' || strncmp($path, "$prefix/", strlen($prefix) + 1) === 0) {
            return $path;
        }

        return $prefix . $path;
    }

    /**
     * Runs smbclient commands on a share. The login goes to a temporary file, never to the command line or the log.
     *
     * @param string $server
     * @param string $share
     * @param string $commands commands separated by ';', names quoted by smb_arg()
     * @param array $output lines printed by smbclient
     * @return bool false when smbclient failed or reported an NT_STATUS error (it exits with 0 after a failed get)
     */
    protected static function run_smbclient($server, $share, $commands, &$output)
    {
        $output = array();
        $dir = rtrim(get_temp_path('smbclient'), '/');
        create_path($dir);

        // a command starting with the .so path is refused by the shell of exec() ("cannot execute binary file"),
        // the same file through a link without .so runs
        $bin = "$dir/smbclient";
        if (!is_link($bin)) {
            shell_exec(sprintf('ln -sf %s %s 2>&1',
                self::shell_quote(getenv('FS_PREFIX') . self::SMBCLIENT_LIB), self::shell_quote(self::shell_path($bin))));
        }

        // there is no smb.conf of the app: an empty one keeps the defaults
        $conf = "$dir/smb.conf";
        if (!file_exists($conf)) {
            file_put_contents($conf, '');
        }

        list($user, $password) = self::find_share_credentials($server, $share);
        $auth = "$dir/auth_" . posix_getpid();
        file_put_contents($auth, "username=$user\npassword=$password\n");

        $cmd = sprintf('%s -s %s -A %s -t %d %s -c %s </dev/null 2>&1',
            self::shell_quote(self::shell_path($bin)), self::shell_quote(self::shell_path($conf)),
            self::shell_quote(self::shell_path($auth)), self::SMBCLIENT_TIMEOUT,
            self::shell_quote("//$server/$share"), self::shell_quote($commands));
        hd_debug_print("smbclient //$server/$share as $user: $commands", true);
        $rc = 0;
        exec($cmd, $output, $rc);
        safe_unlink($auth);

        $ok = ($rc === 0);
        foreach ($output as $line) {
            if (strpos($line, 'NT_STATUS_') !== false) {
                $ok = false;
                break;
            }
        }

        if (!$ok) {
            hd_debug_print("smbclient //$server/$share failed ($rc): " . implode(' | ', array_slice($output, 0, 5)));
        }

        return $ok;
    }

    /**
     * Copies a file of a share to a local file
     *
     * @param string $uri smb://server/share/path
     * @param string $local_path local path for php
     * @return bool
     */
    public static function smb_download($uri, $local_path)
    {
        $parts = self::parse_smb_uri($uri);
        if ($parts === null || $parts[2] === '') {
            return false;
        }

        $src = self::smb_arg($parts[2]);
        $dst = self::smb_arg(self::shell_path($local_path));
        if ($src === null || $dst === null) {
            return false;
        }

        safe_unlink($local_path);
        $output = array();
        $ok = self::run_smbclient($parts[0], $parts[1], "get $src $dst", $output);
        clearstatcache();
        return $ok && file_exists($local_path);
    }

    /**
     * Copies a local file to a share
     *
     * @param string $local_path local path for php
     * @param string $uri smb://server/share/path of the new file
     * @return bool
     */
    public static function smb_upload($local_path, $uri)
    {
        $parts = self::parse_smb_uri($uri);
        if ($parts === null || $parts[2] === '' || !file_exists($local_path)) {
            return false;
        }

        $src = self::smb_arg(self::shell_path($local_path));
        $dst = self::smb_arg($parts[2]);
        if ($src === null || $dst === null) {
            return false;
        }

        $output = array();
        return self::run_smbclient($parts[0], $parts[1], "put $src $dst", $output);
    }

    /**
     * file_put_contents() for a local path or a file on a smbclient share (written through a temporary file)
     *
     * @param string $path
     * @param string $data
     * @return bool
     */
    public static function put_file_contents($path, $data)
    {
        if (!self::is_remote_path($path)) {
            return @file_put_contents($path, $data) !== false;
        }

        $local_path = get_temp_path('smb_upload_' . basename($path));
        $ok = @file_put_contents($local_path, $data) !== false && self::smb_upload($local_path, $path);
        safe_unlink($local_path);
        return $ok;
    }

    /**
     * copy() of a local file or a file on a smbclient share to a local file
     *
     * @param string $path
     * @param string $local_path
     * @return bool
     */
    public static function copy_to_local($path, $local_path)
    {
        return self::is_remote_path($path) ? self::smb_download($path, $local_path) : copy($path, $local_path);
    }

    /**
     * readlines() of a local file or a file on a smbclient share (read from a temporary copy)
     *
     * @param string $path
     * @return array|false
     */
    public static function read_file_lines($path)
    {
        if (!self::is_remote_path($path)) {
            return readlines($path);
        }

        $local_path = get_temp_path('smb_download_' . basename($path));
        $lines = self::smb_download($path, $local_path) ? readlines($local_path) : false;
        safe_unlink($local_path);
        return $lines;
    }

    /**
     * Folder of a share can be opened
     *
     * @param string $uri smb://server/share[/path]
     * @return bool
     */
    public static function smb_is_dir($uri)
    {
        $parts = self::parse_smb_uri($uri);
        if ($parts === null) {
            return false;
        }

        $dir = $parts[2] === '' ? '"/"' : self::smb_arg($parts[2]);
        $output = array();
        return $dir !== null && self::run_smbclient($parts[0], $parts[1], "cd $dir", $output);
    }

    /**
     * Files of a share folder (not its subfolders), like glob_dir()
     *
     * @param string $uri smb://server/share[/path] of the folder
     * @param string|null $pattern regular expression the file name must match
     * @return array|false smb uris of the files, false when the folder can not be read
     */
    public static function smb_list_files($uri, $pattern = null)
    {
        $parts = self::parse_smb_uri($uri);
        if ($parts === null) {
            return false;
        }

        $mask = self::smb_arg($parts[2] === '' ? '*' : "$parts[2]/*");
        if ($mask === null) {
            return false;
        }

        $output = array();
        if (!self::run_smbclient($parts[0], $parts[1], "ls $mask", $output)) {
            // an empty folder: the mask finds nothing
            foreach ($output as $line) {
                if (strpos($line, 'NT_STATUS_NO_SUCH_FILE') !== false) {
                    return array();
                }
            }
            return false;
        }

        $base = rtrim($uri, '/');
        $files = array();
        foreach ($output as $line) {
            // "  name   A   1234  Tue Dec 22 23:45:34 2026", D in the attributes is a folder
            if (!preg_match('/^  (.+?)\s+([A-Z]*)\s+\d+\s+\w{3} \w{3}\s+\d+ \d\d:\d\d:\d\d \d{4}$/', $line, $m)
                || strpos($m[2], 'D') !== false) {
                continue;
            }

            if ($pattern === null || preg_match($pattern, $m[1])) {
                $files[] = "$base/$m[1]";
            }
        }

        return $files;
    }

    /**
     * Network shares mounted by the firmware network manager (it mounts the network folders, the shares opened
     * in the file chooser and the ones requested with write_request()).
     *
     * @return array mount path => attributes (type smb|nfs, server, dir, user_name, password, proto, status)
     */
    public static function get_network_mounts()
    {
        $mounts = array();
        if (!file_exists(self::NETWORK_MOUNT_LIST)) {
            return $mounts;
        }

        $xml = @simplexml_load_string(file_get_contents(self::NETWORK_MOUNT_LIST));
        if ($xml === false) {
            hd_debug_print("Error parsing " . self::NETWORK_MOUNT_LIST);
            return $mounts;
        }

        foreach ($xml->children() as $elt) {
            if ($elt->getName() !== 'mount') {
                continue;
            }

            $attrs = array();
            foreach ($elt->attributes() as $key => $value) {
                $attrs[$key] = (string)$value;
            }

            if (!empty($attrs['path'])) {
                $mounts[rtrim($attrs['path'], '/')] = $attrs;
            }
        }

        return $mounts;
    }

    /**
     * Describes the network share holding a file, so the file can be found again after the share is unmounted
     * (reboot). The password is not kept, it is looked up when mounting (get_network_share_path()).
     *
     * @param string $path file path under a share mounted by the firmware (/tmp/mnt/smb/N/..., /tmp/mnt/network/N/...)
     * @return array|null null for a local file or a share not mounted by the firmware
     */
    public static function make_network_share($path)
    {
        if (self::is_remote_path($path)) {
            $parts = self::parse_smb_uri($path);
            if ($parts === null) {
                return null;
            }

            return array(
                self::SHARE_TYPE => 'smb',
                self::SHARE_SERVER => $parts[0],
                self::SHARE_DIR => $parts[1],
                self::SHARE_USER => '',
                self::SHARE_PROTO => '',
                self::SHARE_PATH => $parts[2],
            );
        }

        if (!preg_match('#^/tmp/mnt/(?:smb|network)/[^/]+#', $path, $m)) {
            return null;
        }

        $mounts = self::get_network_mounts();
        if (!isset($mounts[$m[0]])) {
            hd_debug_print("Share $m[0] is not mounted by the network manager");
            return null;
        }

        $mount = $mounts[$m[0]];
        if (empty($mount['type']) || empty($mount['server']) || !isset($mount['dir'])) {
            return null;
        }

        return array(
            self::SHARE_TYPE => $mount['type'],
            self::SHARE_SERVER => $mount['server'],
            self::SHARE_DIR => $mount['dir'],
            self::SHARE_USER => safe_get_value($mount, 'user_name', ''),
            self::SHARE_PROTO => safe_get_value($mount, 'proto', ''),
            self::SHARE_PATH => ltrim(substr($path, strlen($m[0])), '/'),
        );
    }

    /**
     * Readable location of a share file: smb://server/share/path or nfs://server:/export/path
     *
     * @param array $share
     * @return string
     */
    public static function get_network_share_uri($share)
    {
        $path = $share[self::SHARE_PATH];
        if ($share[self::SHARE_TYPE] === 'nfs') {
            return "nfs://{$share[self::SHARE_SERVER]}:" . rtrim($share[self::SHARE_DIR], '/') . "/$path";
        }

        return "smb://{$share[self::SHARE_SERVER]}/" . trim($share[self::SHARE_DIR], '/') . "/$path";
    }

    /**
     * Readable form of a folder or file path for the user: under a share - the name of its network folder or
     * smb://server/share, on a storage of the box - its name; another path is returned as is
     *
     * @param string $path
     * @return string
     */
    public static function get_readable_path($path)
    {
        if (preg_match('#^/tmp/mnt/storage/(.+)$#', $path, $m)) {
            return $m[1];
        }

        $share = self::make_network_share($path);
        if ($share === null) {
            return $path;
        }

        $rest = $share[self::SHARE_PATH] === '' ? '' : '/' . $share[self::SHARE_PATH];
        foreach (self::parse_network_config() as $folder) {
            $name = safe_get_value($folder, 'name', '');
            if ($name !== ''
                && strcasecmp(safe_get_value($folder, self::PARAM_SERVER, ''), $share[self::SHARE_SERVER]) === 0
                && strcasecmp(trim(safe_get_value($folder, self::PARAM_DIRECTORY, ''), '/'), trim($share[self::SHARE_DIR], '/')) === 0) {
                return $name . $rest;
            }
        }

        return rtrim(self::get_network_share_uri($share), '/');
    }

    /**
     * Current path of a share file, the share is mounted by the firmware network manager if needed.
     *
     * @param array $share made by make_network_share()
     * @return string|false
     */
    public static function get_network_share_path($share)
    {
        $type = $share[self::SHARE_TYPE];
        $server = $share[self::SHARE_SERVER];
        $dir = $share[self::SHARE_DIR];
        $path = $share[self::SHARE_PATH];

        if ($type === 'smb' && self::is_smbclient_access()) {
            // no mounting: a local copy of the file, made again on every call
            $uri = self::get_network_share_uri($share);
            $local_path = get_temp_path('smb_' . hash('crc32b', $uri) . '_' . basename($path));
            if (!self::smb_download($uri, $local_path)) {
                hd_debug_print("Failed to copy $uri");
                return false;
            }
            return $local_path;
        }

        $mounts = self::get_network_mounts();
        foreach ($mounts as $mount_path => $mount) {
            if (safe_get_value($mount, 'type') === $type
                && strcasecmp(safe_get_value($mount, 'server', ''), $server) === 0
                && strcasecmp(trim(safe_get_value($mount, 'dir', ''), '/'), trim($dir, '/')) === 0
                && safe_get_value($mount, 'status', 'mounted') === 'mounted'
                && is_dir($mount_path)) {
                return "$mount_path/$path";
            }
        }

        $params = array(
            'type' => $type,
            'server' => $server,
            'dir' => $dir,
        );

        if ($type === 'smb') {
            $credentials = self::find_smb_credentials($server, $dir, $share[self::SHARE_USER]);
            $params['user_name'] = $credentials[0];
            $params['password'] = $credentials[1];
            $params['proto'] = '';
        } else {
            $params['proto'] = empty($share[self::SHARE_PROTO]) ? self::PROTOCOL_TCP : $share[self::SHARE_PROTO];
        }

        hd_debug_print("Mount $type share $server $dir");
        $mount_path = self::write_request('network_manager', 'mount', count($mounts) + 200, $params, 15);
        if ($mount_path === false) {
            hd_debug_print("Failed to mount $type share $server $dir");
            return false;
        }

        return rtrim($mount_path, '/') . "/$path";
    }

    /**
     * Login of a smb share: from the network folders, then from the logins saved by the firmware file browser.
     *
     * @param string $server
     * @param string $dir
     * @param string $user user the share was mounted with
     * @return array (user, password)
     */
    protected static function find_smb_credentials($server, $dir, $user)
    {
        foreach (self::parse_network_config() as $folder) {
            if ((int)safe_get_value($folder, PARAM_TYPE, -1) === 0
                && strcasecmp(safe_get_value($folder, self::PARAM_SERVER, ''), $server) === 0
                && strcasecmp(trim(safe_get_value($folder, self::PARAM_DIRECTORY, ''), '/'), trim($dir, '/')) === 0) {
                return array(safe_get_value($folder, self::PARAM_USER, 'guest'), safe_get_value($folder, self::PARAM_PASSWORD, ''));
            }
        }

        // smb.auth.N.key = //server, smb.auth.N.value = <kind>:<user>:<password>
        $keys = array();
        $values = array();
        $lines = file_exists(self::SMB_AUTH_CONFIG) ? file(self::SMB_AUTH_CONFIG, FILE_IGNORE_NEW_LINES) : array();
        foreach ($lines as $line) {
            if (preg_match('/^smb\.auth\.(\d+)\.(key|value)\s*=\s*(.*)$/', $line, $m)) {
                if ($m[2] === 'key') {
                    $keys[$m[1]] = trim($m[3]);
                } else {
                    $values[$m[1]] = $m[3];
                }
            }
        }

        foreach ($keys as $n => $key) {
            if (strcasecmp(trim($key, '/'), $server) !== 0 || !isset($values[$n])) {
                continue;
            }

            $auth = explode(':', $values[$n], 3);
            if (count($auth) === 3) {
                return array($auth[1], $auth[2]);
            }
        }

        return array(empty($user) ? 'guest' : $user, '');
    }

    /**
     * @param string $encoded_data smb json encoded or plain path
     * @param string|null $default
     * @return string
     */
    public static function get_folder_info($encoded_data, $default = null)
    {
        if (empty($encoded_data)) {
            return $default;
        }

        // if data not encoded json_decode returns NULL
        $settings = @json_decode($encoded_data, true);
        if (empty($settings)) {
            $select_folder = $encoded_data;
        } else if (isset($settings[PARAM_FILEPATH])) {
            $select_folder = $settings[PARAM_FILEPATH];
        } else {
            $select_folder = '';
            foreach ($settings as $item) {
                if (isset($item[self::PARAM_FOLDERNAME])) {
                    $q = isset($item[self::PARAM_USER]) ? self::get_mount_smb($settings) : self::get_mount_nfs();
                    $select_folder = key($q) . $item[self::PARAM_FOLDERNAME];
                    break;
                }
            }
        }

        return empty($select_folder) ? $default : $select_folder;
    }

    /**
     * @param array $ip_smb
     * @return array
     */
    public static function get_mount_smb($ip_smb)
    {
        $mounts = array();
        foreach ($ip_smb as $k => $vel) {
            $df_smb = self::get_df_smb();
            if (isset($df_smb[str_replace(array('/', '\134'), '', $k)])) {
                $mounts['/tmp/mnt/smb/' . $df_smb[str_replace(array('/', '\134'), '', $k)]][self::PARAM_FOLDERNAME] = $vel[self::PARAM_FOLDERNAME];
                $mounts['/tmp/mnt/smb/' . $df_smb[str_replace(array('/', '\134'), '', $k)]][self::PARAM_IP] = $k;
                if (!empty($vel[self::PARAM_USER])) {
                    $mounts['/tmp/mnt/smb/' . $df_smb[str_replace(array('/', '\134'), '', $k)]][self::PARAM_USER] = $vel[self::PARAM_USER];
                }

                if (!empty($vel[self::PARAM_PASSWORD])) {
                    $mounts['/tmp/mnt/smb/' . $df_smb[str_replace(array('/', '\134'), '', $k)]][self::PARAM_PASSWORD] = $vel[self::PARAM_PASSWORD];
                }
            } else {
                $ret_code = false;
                $n = count($df_smb);
                $username = 'guest';
                $password = '';
                if (!empty($vel[self::PARAM_USER])) {
                    $username = $vel[self::PARAM_USER];
                }

                if (!empty($vel[self::PARAM_PASSWORD])) {
                    $password = $vel[self::PARAM_PASSWORD];
                }

                $path_parts = pathinfo($k);
                $wr = self::write_request('network_manager', 'mount', $n,
                    array(
                        'type' => 'smb',
                        'server' => str_replace('//', "", $path_parts['dirname']),
                        'dir' => $path_parts['basename'],
                        'user_name' => $username,
                        'password' => $password,
                        'proto' => '',
                    ));

                if ($wr === false) {
                    $fn = '/tmp/mnt/smb/' . $n;
                    if (!create_path($fn)) {
                        hd_debug_print("Directory '$fn' was not created");
                    }
                    // the values come from the network folders config and the network, quote them for the shell;
                    // the mount point is created by php (adds $FS_PREFIX itself), the shell needs the prefix explicitly
                    $options = 'posixpaths,rsize=32768,wsize=130048';
                    $exec_string = sprintf('mount -t cifs -o %s %s "$FS_PREFIX"%s 2>&1',
                        self::shell_quote("username=$username,password=$password,$options"),
                        self::shell_quote($k),
                        self::shell_quote($fn));
                    hd_debug_print("Mount string: mount -t cifs -o username=$username,password=***,$options '$k' '$fn'", true);
                    // mount prints nothing on success
                    $ret_code = trim(exec($exec_string));
                    if ($ret_code === '') {
                        $ret_code = false;
                    }
                } else {
                    $fn = $wr;
                }

                if ($ret_code !== false) {
                    $mounts['err_' . $vel[self::PARAM_FOLDERNAME]][self::PARAM_FOLDERNAME] = $vel[self::PARAM_FOLDERNAME];
                    $mounts['err_' . $vel[self::PARAM_FOLDERNAME]][self::PARAM_IP] = $k;
                    $mounts['err_' . $vel[self::PARAM_FOLDERNAME]][self::PARAM_ERR] = trim($ret_code);

                    if (!empty($vel[self::PARAM_USER])) {
                        $mounts['err_' . $vel[self::PARAM_FOLDERNAME]][self::PARAM_USER] = $vel[self::PARAM_USER];
                    }

                    if (!empty($vel[self::PARAM_PASSWORD])) {
                        $mounts['err_' . $vel[self::PARAM_FOLDERNAME]][self::PARAM_PASSWORD] = $vel[self::PARAM_PASSWORD];
                    }
                } else {
                    $mounts[$fn][self::PARAM_FOLDERNAME] = $vel[self::PARAM_FOLDERNAME];
                    $mounts[$fn][self::PARAM_IP] = $k;
                    if (!empty($vel[self::PARAM_USER])) {
                        $mounts[$fn][self::PARAM_USER] = $vel[self::PARAM_USER];
                    }
                    if (!empty($vel[self::PARAM_PASSWORD])) {
                        $mounts[$fn][self::PARAM_PASSWORD] = $vel[self::PARAM_PASSWORD];
                    }
                }
            }
        }
        return $mounts;
    }

    /**
     * @return array
     */
    public static function get_df_smb()
    {
        $df_smb = array();
        $out_mount = file_get_contents('/proc/mounts');
        /** @var array $m */
        // the space keeps the source apart from the mount point, and skips the bind mounts of
        // the same share under other prefixes (/storage/.../tmp/mnt/smb/0)
        if (preg_match_all('|(.+) /tmp/mnt/smb/(.+?) |', $out_mount, $m)) {
            foreach ($m[2] as $k => $v) {
                $df_smb[str_replace(array('/', '\134'), '', $m[1][$k])] = $v;
            }
        }
        return $df_smb;
    }

    /**
     * @param string $server_id
     * @param string $cmd_name
     * @param int $cmd_id
     * @param array $params
     * @param int $timeout seconds to wait for the reply
     * @return false|string
     */
    public static function write_request($server_id, $cmd_name, $cmd_id, $params, $timeout = 1)
    {
        $dir_path = "/tmp/run/ipc__$server_id";
        if (!is_dir($dir_path)) {
            return false;
        }

        $pid = posix_getpid();
        $path = "$dir_path/$cmd_name.$pid-$cmd_id.cmd";
        $tmp_path = "$path.tmp";

        $fp = fopen($tmp_path, 'wb');
        if ($fp === false) {
            return false;
        }

        foreach ($params as $key => $value) {
            // not fprintf: a '%' in a value (password) is not a format; a line break would start a new key
            fwrite($fp, "$key = " . str_replace(array("\r", "\n"), '', $value) . "\n");
        }

        fclose($fp);

        if (false === rename($tmp_path, $path)) {
            safe_unlink($tmp_path);
            return false;
        }

        $path = "$dir_path/$cmd_name.$pid-$cmd_id.res";
        $wait_until = microtime(true) + max(1, $timeout);
        do {
            usleep(250000);
            clearstatcache();
        } while (!file_exists($path) && microtime(true) < $wait_until);

        if (!file_exists($path)) {
            return false;
        }

        $res = parse_ini_file($path, true);
        safe_unlink($path);
        $path = '/tmp/run/network_mount_list.xml';
        if (!file_exists($path)) {
            return false;
        }

        $xml = simplexml_load_string(file_get_contents($path));
        if ($xml === false) {
            hd_debug_print("Error parsing $path.");
            return false;
        }

        foreach ($xml->children() as $elt) {
            $elt_name = $elt->getName();
            if ($elt_name !== 'mount') {
                continue;
            }

            $id = (int)$elt['id'];
            $path = (string)$elt['path'];
            $type = (string)$elt['type'];
            if (($id === (int)$res['id']) && ($type === $params['type'])) {
                return $path;
            }
        }

        return false;
    }

    /**
     * @return array
     */
    public static function get_mount_nfs()
    {
        $d = array();
        $ip_nfs = self::get_network_folder_nfs();
        $df_nfs = self::get_df_nfs();
        foreach ($ip_nfs as $k => $vel) {
            if (isset($df_nfs[$k])) {
                $d['/tmp/mnt/network/' . $df_nfs[$k]][self::PARAM_FOLDERNAME] = $vel[self::PARAM_FOLDERNAME];
                $d['/tmp/mnt/network/' . $df_nfs[$k]][self::PARAM_IP] = $k;
                $d['/tmp/mnt/network/' . $df_nfs[$k]][self::PARAM_PROTOCOL] = $vel[self::PARAM_PROTOCOL];
            } else {
                $q = false;
                $n = count($df_nfs) + 100;
                $wr = self::write_request('network_manager', 'mount', $n,
                    array(
                        'type' => 'nfs',
                        'server' => $vel[self::PARAM_SERVER],
                        'dir' => $vel[self::PARAM_DIRECTORY],
                        'proto' => $vel[self::PARAM_PROTOCOL],
                    ));

                if ($wr === false) {
                    $fn = '/tmp/mnt/network/' . $n;
                    if (!create_path($fn)) {
                        hd_debug_print("Directory '$fn' was not created");
                    }
                    // mount prints nothing on success, shell_exec() returns null for no output
                    $q = trim((string)shell_exec(sprintf('mount -t nfs -o %s %s "$FS_PREFIX"%s 2>&1',
                        self::shell_quote($vel[self::PARAM_PROTOCOL]), self::shell_quote($k), self::shell_quote($fn))));
                    if ($q === '') {
                        $q = false;
                    }
                } else {
                    $fn = $wr;
                }

                if ($q !== false) {
                    $d['err_' . $vel[self::PARAM_FOLDERNAME]][self::PARAM_FOLDERNAME] = $vel[self::PARAM_FOLDERNAME];
                    $d['err_' . $vel[self::PARAM_FOLDERNAME]][self::PARAM_IP] = $k;
                    $d['err_' . $vel[self::PARAM_FOLDERNAME]][self::PARAM_PROTOCOL] = $vel[self::PARAM_PROTOCOL];
                    $d['err_' . $vel[self::PARAM_FOLDERNAME]][self::PARAM_ERR] = trim($q);
                } else {
                    $d[$fn][self::PARAM_FOLDERNAME] = $vel[self::PARAM_FOLDERNAME];
                    $d[$fn][self::PARAM_PROTOCOL] = $vel[self::PARAM_PROTOCOL];
                    $d[$fn][self::PARAM_IP] = $k;
                }
            }
        }
        return $d;
    }

    /**
     * @return array
     */
    public static function get_network_folder_nfs()
    {
        $nfs = array();
        $network_folder = self::parse_network_config();
        if (count($network_folder) > 0) {
            foreach ($network_folder as $v) {
                if ((int)$v[PARAM_TYPE] !== 1) continue;

                $p = ((int)$v[self::PARAM_PROTOCOL] === 1) ? self::PROTOCOL_TCP : self::PROTOCOL_UDP;
                $nfs[$v[self::PARAM_SERVER] . ':' . $v[self::PARAM_DIRECTORY]][self::PARAM_PROTOCOL] = $p;
                $nfs[$v[self::PARAM_SERVER] . ':' . $v[self::PARAM_DIRECTORY]][self::PARAM_FOLDERNAME] = $v[PARAM_NAME];
                $nfs[$v[self::PARAM_SERVER] . ':' . $v[self::PARAM_DIRECTORY]][self::PARAM_SERVER] = $v[self::PARAM_SERVER];
                $nfs[$v[self::PARAM_SERVER] . ':' . $v[self::PARAM_DIRECTORY]][self::PARAM_DIRECTORY] = $v[self::PARAM_DIRECTORY];
            }
        }

        return $nfs;
    }

    /**
     * @return array
     */
    protected static function parse_network_config()
    {
        $network_folder = array();
        if (file_exists(self::NETWORK_CONFIG)) {
            // raw: a password or name like 'no', 'off', 'none' or with '!', '{', '"' is kept as written
            $network = parse_ini_file(self::NETWORK_CONFIG, true, INI_SCANNER_RAW);
            if (!is_array($network)) {
                hd_debug_print("Error parsing " . self::NETWORK_CONFIG);
                return $network_folder;
            }

            foreach ($network as $k => $v) {
                /** @var array $m */
                if (preg_match('/(.*)\.(.*)/', $k, $m)) {
                    $network_folder[$m[2]][$m[1]] = $v;
                }
            }
        }
        return $network_folder;
    }

    /**
     * @return array
     */
    public static function get_df_nfs()
    {
        $df_nfs = array();
        $out_mount = file_get_contents('/proc/mounts');
        /** @var array $m */
        if (preg_match_all('|(.+) /tmp/mnt/network/(.+?) |', $out_mount, $m)) {
            foreach ($m[2] as $k => $v) {
                $df_nfs[$m[1][$k]] = $v;
            }
        }
        return $df_nfs;
    }

    /**
     * @param int $info
     * @return array
     */
    public function get_mount_all_smb($info)
    {
        switch ($info) {
            case 1:
                // only network folders
                $ip = self::get_ip_network_folder_smb();
                break;
            case 2:
                // network folders and network folders + SMB search
                $ip = safe_merge_array($this->get_ip_server_shares_smb(), self::get_ip_network_folder_smb());
                break;
            case 3:
                // only SMB search
                $ip = $this->get_ip_server_shares_smb();
                break;
            default:
                $ip = array();
        }

        return self::get_mount_smb($ip);
    }

    /**
     * @return array
     */
    public static function get_ip_network_folder_smb()
    {
        $d = array();
        $network_folder_smb = self::get_network_folder_smb();
        foreach ($network_folder_smb as $k => $v) {
            // anchored: unanchored, a host name such as 'nas192.168.1.5x' counted as an address
            if (!preg_match('/^((25[0-5]|2[0-4]\d|[01]?\d\d?)\.){3}(25[0-5]|2[0-4]\d|[01]?\d\d?)$/', $k)) {
                $out = shell_exec(self::get_nmblookup_path() . ' ' . self::shell_quote($k) . ' -S');
                /** @var array $m */
                if (preg_match('/(.*) (.*)<00>/', $out, $m)) {
                    $ip = '//' . $m[1] . '/';
                    if ($m[2] === (string)$k) {
                        foreach ($v as $key => $vel) {
                            $d[$ip . $key] = $vel;
                        }
                    }
                }
            } else {
                foreach ($v as $key => $vel) {
                    $d['//' . $k . '/' . $key] = $vel;
                }
            }
        }
        return $d;
    }

    /**
     * @return array
     */
    public static function get_network_folder_smb()
    {
        $d = array();
        $network_folder = self::parse_network_config();
        if (count($network_folder) > 0) {
            foreach ($network_folder as $v) {
                if ((int)$v['type'] !== 0) continue;

                // a folder without a login must not get the login of the folder before it
                $dd = array('foldername' => $v['name']);
                if (!empty($v['user'])) {
                    $dd['user'] = $v['user'];
                }
                if (!empty($v['password'])) {
                    $dd['password'] = $v['password'];
                }
                $d[$v['server']][$v['directory']] = $dd;
            }
        }

        return $d;
    }

    /**
     * @return string
     */
    public static function get_nmblookup_path()
    {
        $cmd = '&&$FS_PREFIX/firmware_ext/smbserver/bin/nmblookup --configfile=$FS_PREFIX/etc/samba/smb.conf';
        if (file_exists('/firmware_ext/smbserver/lib')) {
            // android
            $path = 'export LD_LIBRARY_PATH=$FS_PREFIX/firmware_ext/smbserver/lib:$FS_PREFIX/firmware/lib:$LD_LIBRARY_PATH';
        } else if (file_exists('/firmware/bin/nmblookup')) {
            // sigma
            $path = 'export LD_LIBRARY_PATH=/firmware/lib:$LD_LIBRARY_PATH';
            $cmd = '&&/firmware/bin/nmblookup';
        } else {
            $path = 'export LD_LIBRARY_PATH=$FS_PREFIX/lib:$FS_PREFIX/firmware/lib:$LD_LIBRARY_PATH';
        }

        hd_debug_print("nmblookup: $path$cmd");
        return $path . $cmd;
    }

    /**
     * @return array
     */
    public function get_ip_server_shares_smb()
    {
        $d = array();
        $my_ip = get_ip_address();
        $server_shares_smb = $this->get_server_shares_smb();
        foreach ($server_shares_smb as $k => $v) {
            //hd_debug_print("server shares: $k");
            // $k is a server name found on the network: never let it reach the shell unquoted
            $out = shell_exec(self::get_nmblookup_path() . ' ' . self::shell_quote($k) . ' -R');
            /** @var array $m */
            if (preg_match('/(.*) (.*)<00>/', $out, $m)) {
                if ($my_ip === $m[1]) {
                    continue;
                }

                $ip = '//' . $m[1] . '/';
                if ($m[2] === (string)$k) {
                    foreach ($v as $key => $vel) {
                        $vel[self::PARAM_FOLDERNAME] = $key . ' in ' . $k;
                        $d[$ip . $key] = $vel;
                    }
                }
            }
        }
        return $d;
    }

    /**
     * @return array
     */
    public function get_server_shares_smb()
    {
        $d = array();
        $data = $this->get_xdomains();
        foreach ($data as $domain) {
            $data = $this->get_workgroup_servers($domain['name']);
            foreach ($data as $shares) {
                $d[$shares['name']] = $this->get_server_shares($shares['name']);
            }
        }
        return $d;
    }

    /**
     * @return array
     */
    public function get_xdomains()
    {
        return ($this->execute('-X') !== 0) ? array() : self::parse_smbtree_output($this->smb_tree_output);
    }

    /**
     * @param string $args
     * @return int
     */
    private function execute($args = '')
    {
        // the library path is set by the shell: an $env array would replace the whole environment
        // (no FS_PREFIX and PATH, and '$FS_PREFIX' in it is not expanded), so on Android smbtree was not found
        $cmd = 'LD_LIBRARY_PATH="$FS_PREFIX/firmware/lib:$LD_LIBRARY_PATH" "$FS_PREFIX"/firmware/bin/smbtree'
            . " {$this->get_auth_options()} {$this->get_debug_level()} $args";
        hd_debug_print("smbtree exec: $cmd", true);
        /** @var array $pipes */
        $process = proc_open($cmd, $this->descriptor_spec, $pipes);

        if (is_resource($process)) {
            fclose($pipes[0]);
            $this->smb_tree_output = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            fclose($pipes[2]);

            // Важно закрывать все каналы перед вызовом
            // proc_close во избежание мертвой блокировки
            $this->return_value = proc_close($process);
        }

        return $this->return_value;
    }

    /**
     * @return string
     */
    private function get_auth_options()
    {
        return ($this->is_no_pass()) ? '-N' : '';
    }

    /**
     * @return bool
     */
    private function is_no_pass()
    {
        return $this->no_pass;
    }

    /**
     * @return string
     */
    private function get_debug_level()
    {
        return '--debuglevel ' . $this->debug_level;
    }

    /**
     * @param string $input_lines
     * @return array
     */
    private static function parse_smbtree_output($input_lines)
    {
        $output = array();

        if (empty($input_lines)) {
            return array();
        }

        $output_lines = explode("\n", $input_lines);
        if ($output_lines === false) {
            return array();
        }

        foreach ($output_lines as $line) {
            if (!empty($line)) {
                $detail_info = explode("\t", $line);

                if (count($detail_info)) {
                    $q = safe_get_value($detail_info,1, '');
                    $output[$detail_info[0]] = array
                    (
                        'name' => $detail_info[0],
                        'comment' => $q,
                    );
                }
            }
        }

        return $output;
    }

    /**
     * @param string $domain
     * @return array
     */
    public function get_workgroup_servers($domain)
    {
        return ($this->execute('-W ' . self::shell_quote($domain)) !== 0) ? array() : self::parse_smbtree_output($this->smb_tree_output);
    }

    /**
     * @param string $server
     * @return array
     */
    public function get_server_shares($server)
    {
        return ($this->execute('-E ' . self::shell_quote($server)) !== 0) ? array() : self::parse_smbtree_output($this->smb_tree_output);
    }
}
