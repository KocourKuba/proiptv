<?php
/**
 * The MIT License (MIT)
 *
 * @Author: sharky72 (https://github.com/KocourKuba)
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

require_once 'lib/gcomps_factory.php';
require_once 'lib/text_width.php';

/**
 * Components of the card of a series (r25+), the look of the series page of the Melange plugin: the title, the ratings,
 * the facts, the cast and the description on the left, the portrait poster on the right, the buttons, the line of the
 * seasons and the row of the episodes under them. Only draws what the card screen gives it, the keys are of the screen.
 *
 * The data (all texts are ready to show, TR::load):
 *   title, chips (list of texts), facts, cast_label, cast, desc, desc_top (first shown line of desc), poster,
 *   buttons: list of array(id, caption, icon or '', icon size or 0 for BTN_ICON), btn_sel: id of the selected button,
 *   season_word, seasons: list of tab labels (fewer than two: no tabs), season_sel: index of the open season,
 *   count: the count of the episodes of the open season,
 *   episodes: list of array(title, line, poster, watched, share), ep_sel: index of the selected episode,
 *   zone: ZONE_BUTTONS, ZONE_SEASONS or ZONE_EPISODES - where the focus is
 */
class Vod_Series_Card_View
{
    const ZONE_BUTTONS = 0;
    const ZONE_SEASONS = 1;
    const ZONE_EPISODES = 2;

    const MARGIN_X = 130;
    const TEXT_W = 1210;

    const POSTER_W = 420;
    const POSTER_H = 630;
    const POSTER_X = 1400;
    const POSTER_Y = 50;

    const TITLE_Y = 56;
    const TITLE_SIZE = 64;
    const TITLE_MIN_SIZE = 48;

    const CHIP_H = 44;
    const CHIP_PAD = 12;
    const CHIP_GAP = 10;
    const CHIP_SIZE = 26;

    const TEXT_SIZE = 30;
    const LINE_STEP = 46;
    const DESC_STEP = 37;
    // the whole description is wrapped, P+/P- scroll it
    const DESC_MAX_LINES = 100;
    const SCROLL_W = 4;
    const SCROLL_TRACK_COLOR = '#FFFFFF30';
    const SCROLL_THUMB_COLOR = '#FFFFFFC0';

    const BTN_Y = 545;
    const BTN_H = 64;
    const BTN_PAD = 28;
    const BTN_GAP = 16;
    const BTN_ICON = 32;
    const BTN_ICON_GAP = 12;
    // the icon of a button without a caption (img/fav_*.png, img/eye_*.png are 48x48)
    const BTN_SOLO_ICON = 36;
    // the key images of the firmware (green.png, blue.png) have a wide transparent border, the key is ~60% of them
    const BTN_KEY_ICON = 48;
    const BTN_KEY_BORDER = 10;
    const BTN_KEY_GAP = 2;
    // a label centered in the button draws the capitals ~4 px low (its box keeps room for the descenders), measured on
    // the Dune8K: the button centre 576, the play icon 577, the capitals 581
    const BTN_TEXT_UP = 4;
    const BTN_RADIUS = 12;

    const TABS_Y = 633;
    const TAB_H = 52;
    const TAB_PAD = 14;
    const TAB_GAP = 8;
    const COUNT_SIZE = 26;

    const ROW_Y = 705;
    const STILL_W = 384;
    const STILL_H = 216;
    const STILL_STEP = 408;
    const ROW_VISIBLE = 4;
    const RING_W = 6;
    const BAR_H = 6;
    const MARK_SIZE = 44;
    const MARK_INSET = 12;
    const MARK_ICON = 30;
    const CELL_TITLE_SIZE = 28;
    const CELL_LINE_SIZE = 24;
    // the stub icon is square (256x256): centered in the frame, not stretched to 16:9
    const STUB_SIZE = 150;

    const TEXT1_COLOR = '#FFFFE0FF';
    const TEXT2_COLOR = '#AFAFA0FF';
    const TEXT3_COLOR = '#808080FF';
    // the year and the country, as in the classic card
    const HIGHLIGHT_COLOR = '#FFFF40FF';
    const ON_ACCENT_COLOR = '#FFFFFFFF';
    const ACCENT_COLOR = '#366CFFFF';
    const SURFACE_COLOR = '#FFFFFF24';
    const NO_PHOTO_COLOR = '#262626FF';
    const RING_COLOR = '#FFFFFFFF';
    const BAR_DONE_COLOR = '#FFFFFFFF';
    const BAR_REST_COLOR = '#404040FF';

    const POSTER_LOADING_URL = 'plugin_file://%shell_ext%/icons/loading_movie_poster.png';
    const POSTER_FAILED_URL = 'plugin_file://%shell_ext%/icons/no_movie_poster.png';
    const STUB_URL = 'plugin_file://icons/vod_folder.png';

    /**
     * First shown episode of a row of $count with $sel selected: the selection goes in the first two places, then the
     * row moves under it
     *
     * @param int $sel
     * @param int $count
     * @return int
     */
    public static function get_row_offset($sel, $count)
    {
        return max(0, min($sel - 1, $count - self::ROW_VISIBLE));
    }

    /**
     * @param array $data
     * @return array children of the page panel
     */
    public static function get_defs($data)
    {
        $defs = array();

        if (!empty($data['poster'])) {
            $defs[] = GComps_Factory::get_image_def(
                GComp_Geom::place_top_left(self::POSTER_W, self::POSTER_H, self::POSTER_X, self::POSTER_Y), null,
                $data['poster'], true, true, self::POSTER_LOADING_URL, self::POSTER_FAILED_URL);
        }

        $x = self::MARGIN_X;
        $y = self::TITLE_Y;
        $defs[] = GComps_Factory::label(GComp_Geom::place_top_left(self::TEXT_W, self::TITLE_SIZE + 16, $x, $y), null,
            $data['title'], 1, self::TEXT1_COLOR, self::TITLE_SIZE, null,
            array('min_font_size' => self::TITLE_MIN_SIZE, 'fit' => GCOMP_TEXT_FIT_APPEND_ELLIPSIS));
        $y += self::TITLE_SIZE + 26;

        if (!empty($data['chips'])) {
            self::add_chips($defs, $data['chips'], $x, $y);
            $y += self::CHIP_H + 16;
        }

        if (!empty($data['facts'])) {
            self::add_facts($defs, $data['facts'], $x, $y, self::TEXT_W);
            $y += self::LINE_STEP;
        }

        if ($data['cast'] !== '') {
            $label_w = Text_Width::get($data['cast_label'], self::TEXT_SIZE);
            $defs[] = self::make_label($data['cast_label'], $x, $y, $label_w, self::TEXT3_COLOR, self::TEXT_SIZE);
            $cast_x = $label_w + 12;
            $defs[] = self::make_label($data['cast'], $x + $cast_x, $y, self::TEXT_W - $cast_x, self::TEXT2_COLOR, self::TEXT_SIZE);
            $y += self::LINE_STEP;
        }

        self::add_description($defs, $data);
        self::add_buttons($defs, $data);
        self::add_seasons($defs, $data);
        self::add_episodes($defs, $data);

        return $defs;
    }

    /**
     * The ratings and the age of a movie as the chips show them: "IMDb 6.6", "КП 7.0", "16+"
     *
     * @param array $info PluginMovie info
     * @return string[]
     */
    public static function get_info_chips($info)
    {
        $chips = array();
        foreach (array('IMDb' => PluginMovie::rate_imdb, TR::load('vod_card_kp') => PluginMovie::rate_kinopoisk) as $name => $key) {
            $rating = safe_get_value($info, $key, '');
            if (is_numeric($rating) && (float)$rating > 0) {
                // one decimal as the rating sites show it: "6.645" -> "6.6"
                $chips[] = $name . ' ' . number_format((float)$rating, 1, '.', '');
            }
        }
        // some providers give the age as "age18+"
        $age = trim(preg_replace('/^age\s*/i', '', (string)safe_get_value($info, PluginMovie::rate_mpaa, '')));
        if ($age !== '') {
            $chips[] = $age;
        }

        return $chips;
    }

    /**
     * The facts of a movie for add_facts(): the year and the country first in yellow as in the classic card, the length
     * and the genres after them (a label placed after the long genres would be off: the measured width of a long text
     * is not exact)
     *
     * @param array $info PluginMovie info
     * @param string $length the length text, empty - none
     * @return array list of array(text, highlighted)
     */
    public static function get_info_facts($info, $length = '')
    {
        $year_country = array();
        if ((int)safe_get_value($info, PluginMovie::year, -1) > 0) {
            $year_country[] = (string)$info[PluginMovie::year];
        }
        $year_country[] = trim((string)safe_get_value($info, PluginMovie::country, ''));
        $facts = array(
            array(implode(', ', array_filter($year_country, 'strlen')), true),
            array($length, false),
            array(trim((string)safe_get_value($info, PluginMovie::genres_str, '')), false),
        );
        foreach ($facts as $i => $fact) {
            if ($fact[0] === '') {
                unset($facts[$i]);
            }
        }

        return array_values($facts);
    }

    /**
     * @param string[] $chips
     * @return int the width add_chips() takes, without the gap after the last chip
     */
    public static function get_chips_width($chips)
    {
        $width = 0;
        foreach ($chips as $chip) {
            $width += Text_Width::get($chip, self::CHIP_SIZE) + 2 * self::CHIP_PAD + self::CHIP_GAP;
        }

        return max(0, $width - self::CHIP_GAP);
    }

    /**
     * The chips in one line
     *
     * @param array $defs
     * @param string[] $chips
     * @param int $x
     * @param int $y top of the chips, they are CHIP_H high
     * @return int x after the last chip and its gap
     */
    public static function add_chips(&$defs, $chips, $x, $y)
    {
        foreach ($chips as $chip) {
            $w = Text_Width::get($chip, self::CHIP_SIZE) + 2 * self::CHIP_PAD;
            $defs[] = GComps_Factory::get_rect_def(GComp_Geom::place_top_left($w, self::CHIP_H, $x, $y), null, self::SURFACE_COLOR);
            $defs[] = self::make_centered_label($chip, $x, $y, $w, self::CHIP_H, self::TEXT1_COLOR, self::CHIP_SIZE);
            $x += $w + self::CHIP_GAP;
        }

        return $x;
    }

    /**
     * One line of facts separated by dots, each in its own color; what does not fit gets an ellipsis
     *
     * @param array $defs
     * @param array $facts list of array(text, highlighted)
     * @param int $x
     * @param int $y
     * @param int $width
     * @return void
     */
    public static function add_facts(&$defs, $facts, $x, $y, $width)
    {
        $sep = ' · ';
        // exact advances: the margin of Text_Width::get() would leave uneven gaps between the labels
        $sep_w = Text_Width::get($sep, self::TEXT_SIZE, true);
        $right = $x + $width;
        foreach ($facts as $i => $fact) {
            if ($i > 0) {
                if ($x + $sep_w >= $right) break;

                $defs[] = self::make_label($sep, $x, $y, $sep_w, self::TEXT2_COLOR, self::TEXT_SIZE);
                $x += $sep_w;
            }
            $w = Text_Width::get($fact[0], self::TEXT_SIZE, true);
            $defs[] = self::make_label($fact[0], $x, $y, min($w + 4, $right - $x), $fact[1] ? self::HIGHLIGHT_COLOR : self::TEXT2_COLOR, self::TEXT_SIZE);
            $x += $w;
            if ($x >= $right) break;
        }
    }

    /**
     * Where the description goes: it takes the place between the lines above it (the ratings, the facts and the cast
     * may be missing) and the buttons
     *
     * @param array $data
     * @return array y of the first line, lines that fit, all lines of the description
     */
    public static function get_desc_layout($data)
    {
        $y = self::TITLE_Y + self::TITLE_SIZE + 26;
        if (!empty($data['chips'])) {
            $y += self::CHIP_H + 16;
        }
        if (!empty($data['facts'])) {
            $y += self::LINE_STEP;
        }
        if ($data['cast'] !== '') {
            $y += self::LINE_STEP;
        }
        $y += 8;

        $visible = max(0, (int)((self::BTN_Y - 24 - $y) / self::DESC_STEP));
        $lines = $data['desc'] === '' ? array() : Text_Width::wrap($data['desc'], self::TEXT_SIZE, self::TEXT_W, self::DESC_MAX_LINES);

        return array($y, $visible, $lines);
    }

    /**
     * The whole description in a clipping panel, 'desc_top' (first shown line) moves it. A scroll bar at its right
     * shows that there is more of it (P+/P-)
     *
     * @param array $defs
     * @param array $data
     * @return void
     */
    protected static function add_description(&$defs, $data)
    {
        list($y, $visible, $lines) = self::get_desc_layout($data);
        $count = count($lines);
        if ($count === 0 || $visible === 0) {
            return;
        }

        $top = max(0, min($count - $visible, (int)$data['desc_top']));
        $children = array();
        foreach ($lines as $i => $line) {
            $children[] = self::make_label($line, 0, ($i - $top) * self::DESC_STEP, self::TEXT_W, self::TEXT2_COLOR, self::TEXT_SIZE);
        }
        $height = $visible * self::DESC_STEP;
        $defs[] = GComps_Factory::get_panel_def('desc', GComp_Geom::place_top_left(self::TEXT_W, $height, self::MARGIN_X, $y), null, $children);

        if ($count > $visible) {
            $bar_x = self::MARGIN_X + self::TEXT_W + 14;
            $thumb_h = max(20, (int)($height * $visible / $count));
            $thumb_y = (int)(($height - $thumb_h) * $top / ($count - $visible));
            $defs[] = GComps_Factory::get_rect_def(GComp_Geom::place_top_left(self::SCROLL_W, $height, $bar_x, $y), null, self::SCROLL_TRACK_COLOR);
            $defs[] = GComps_Factory::get_rect_def(GComp_Geom::place_top_left(self::SCROLL_W, $thumb_h, $bar_x, $y + $thumb_y), null, self::SCROLL_THUMB_COLOR);
        }
    }

    /**
     * @param array $defs
     * @param array $data
     * @return void
     */
    protected static function add_buttons(&$defs, $data)
    {
        $x = self::MARGIN_X;
        foreach ($data['buttons'] as $button) {
            list($id, $caption, $icon) = $button;
            $icon_size = empty($button[3]) ? self::BTN_ICON : $button[3];
            $selected = $id === $data['btn_sel'];
            $focused = $selected && $data['zone'] === self::ZONE_BUTTONS;
            if ($caption === '') {
                // an icon only button: the hint of its remote key (if any) and the icon
                $key_icon = isset($button[4]) ? $button[4] : '';
                $key_w = empty($key_icon) ? 0 : self::BTN_KEY_ICON - self::BTN_KEY_BORDER + self::BTN_KEY_GAP;
                $pad = (self::BTN_H - $icon_size) / 2;
                $w = $key_w + $icon_size + 2 * $pad;
                self::add_plate($defs, $x, self::BTN_Y, $w, self::BTN_H, self::BTN_RADIUS, $focused);
                if (!empty($key_icon)) {
                    // the key image has a wide transparent border: it starts outside the padding
                    $defs[] = GComps_Factory::get_image_def(GComp_Geom::place_top_left(self::BTN_KEY_ICON, self::BTN_KEY_ICON,
                        $x + $pad - self::BTN_KEY_BORDER, self::BTN_Y + (self::BTN_H - self::BTN_KEY_ICON) / 2), null, $key_icon, true);
                }
                $defs[] = GComps_Factory::get_image_def(GComp_Geom::place_top_left($icon_size, $icon_size,
                    $x + $pad + $key_w, self::BTN_Y + $pad), null, $icon, true);
                $x += $w + self::BTN_GAP;
                continue;
            }

            $text_w = Text_Width::get($caption, self::TEXT_SIZE);
            $icon_w = empty($icon) ? 0 : $icon_size + self::BTN_ICON_GAP;
            $w = $text_w + $icon_w + 2 * self::BTN_PAD;

            self::add_plate($defs, $x, self::BTN_Y, $w, self::BTN_H, self::BTN_RADIUS, $focused);
            if (!empty($icon)) {
                $defs[] = GComps_Factory::get_image_def(GComp_Geom::place_top_left($icon_size, $icon_size, $x + self::BTN_PAD,
                    self::BTN_Y + (self::BTN_H - $icon_size) / 2), null, $icon, true);
            }
            $defs[] = self::make_centered_label($caption, $x + self::BTN_PAD + $icon_w, self::BTN_Y - self::BTN_TEXT_UP, $text_w + 4, self::BTN_H,
                $focused ? self::ON_ACCENT_COLOR : self::TEXT1_COLOR, self::TEXT_SIZE);

            $x += $w + self::BTN_GAP;
        }
    }

    /**
     * "Season" and the tabs of the seasons, the count of the episodes of the open season after them. A series without
     * seasons or with one season has only the text
     *
     * @param array $defs
     * @param array $data
     * @return void
     */
    protected static function add_seasons(&$defs, $data)
    {
        $x = self::MARGIN_X;
        $y = self::TABS_Y;
        $seasons = $data['seasons'];

        if (count($seasons) < 2) {
            $parts = array();
            if (count($seasons) === 1) {
                $parts[] = $data['season_word'] . ' ' . $seasons[0];
            }
            $parts[] = $data['count'];
            $text = implode(' · ', array_filter($parts, 'strlen'));
            $defs[] = self::make_centered_label($text, $x, $y, self::TEXT_W, self::TAB_H, self::TEXT2_COLOR, self::TEXT_SIZE, HALIGN_LEFT);
            return;
        }

        $word_w = Text_Width::get($data['season_word'], self::TEXT_SIZE);
        $defs[] = self::make_centered_label($data['season_word'], $x, $y, $word_w + 4, self::TAB_H, self::TEXT2_COLOR, self::TEXT_SIZE, HALIGN_LEFT);
        $x += $word_w + 16;

        $widths = array();
        foreach ($seasons as $label) {
            $widths[] = max(self::TAB_H, Text_Width::get($label, self::TEXT_SIZE) + 2 * self::TAB_PAD);
        }

        // the window of the tabs: the open season is always whole in it, a hidden tab on a side gets an ellipsis there
        $count_w = Text_Width::get($data['count'], self::COUNT_SIZE);
        $dots_w = Text_Width::get('...', self::TEXT_SIZE) + self::TAB_GAP;
        $room = self::MARGIN_X + self::TEXT_W - $x - $count_w - 24 - 2 * $dots_w;
        $sel = max(0, min(count($seasons) - 1, $data['season_sel']));
        list($first, $last) = self::get_tabs_window($widths, $sel, $room);

        if ($first > 0) {
            $defs[] = self::make_centered_label('...', $x, $y, $dots_w, self::TAB_H, self::TEXT2_COLOR, self::TEXT_SIZE, HALIGN_LEFT);
            $x += $dots_w;
        }

        $in_tabs = $data['zone'] === self::ZONE_SEASONS;
        for ($i = $first; $i <= $last; $i++) {
            $w = $widths[$i];
            $color = self::TEXT2_COLOR;
            if ($i === $sel) {
                // the cursor of the seasons stays rectangular, as the frame of the episode
                $defs[] = GComps_Factory::get_rect_def(GComp_Geom::place_top_left($w, self::TAB_H, $x, $y), null,
                    $in_tabs ? self::ACCENT_COLOR : self::SURFACE_COLOR);
                $color = $in_tabs ? self::ON_ACCENT_COLOR : self::TEXT1_COLOR;
            }
            $defs[] = self::make_centered_label($seasons[$i], $x, $y, $w, self::TAB_H, $color, self::TEXT_SIZE);
            $x += $w + self::TAB_GAP;
        }

        if ($last < count($seasons) - 1) {
            $defs[] = self::make_centered_label('...', $x, $y, $dots_w, self::TAB_H, self::TEXT2_COLOR, self::TEXT_SIZE, HALIGN_LEFT);
            $x += $dots_w;
        }

        $defs[] = self::make_centered_label($data['count'], $x + 24 - self::TAB_GAP, $y, $count_w + 4, self::TAB_H,
            self::TEXT2_COLOR, self::COUNT_SIZE, HALIGN_LEFT);
    }

    /**
     * Tabs that fit in $room with tab $sel among them
     *
     * @param int[] $widths
     * @param int $sel
     * @param int $room
     * @return int[] first and last shown tab
     */
    protected static function get_tabs_window($widths, $sel, $room)
    {
        // the window keeps the start of the line while it can
        $first = $sel;
        for ($i = 0; $i < $sel; $i++) {
            if (self::get_tabs_width($widths, $i, $sel) <= $room) {
                $first = $i;
                break;
            }
        }

        $last = $sel;
        while ($last + 1 < count($widths) && self::get_tabs_width($widths, $first, $last + 1) <= $room) {
            $last++;
        }

        return array($first, $last);
    }

    /**
     * @param int[] $widths
     * @param int $first
     * @param int $last
     * @return int width of the tabs from $first to $last with the gaps between them
     */
    protected static function get_tabs_width($widths, $first, $last)
    {
        $width = 0;
        for ($i = $first; $i <= $last; $i++) {
            $width += $widths[$i];
        }

        return $width + ($last - $first) * self::TAB_GAP;
    }

    /**
     * The row of the episodes in a panel as wide as the screen: the cut episode at the right edge shows there is more
     *
     * @param array $defs
     * @param array $data
     * @return void
     */
    protected static function add_episodes(&$defs, $data)
    {
        $episodes = $data['episodes'];
        $count = count($episodes);
        if ($count === 0) {
            return;
        }

        $sel = max(0, min($count - 1, $data['ep_sel']));
        $first = self::get_row_offset($sel, $count);
        $last = min($count - 1, $first + self::ROW_VISIBLE);
        $top = self::RING_W;

        $children = array();
        for ($i = $first; $i <= $last; $i++) {
            $episode = $episodes[$i];
            $x = self::MARGIN_X + ($i - $first) * self::STILL_STEP;

            if ($i === $sel && $data['zone'] === self::ZONE_EPISODES) {
                $outer_w = self::STILL_W + 2 * self::RING_W;
                $outer_h = self::STILL_H + 2 * self::RING_W;
                $ring_x = $x - self::RING_W;
                $children[] = GComps_Factory::get_rect_def(GComp_Geom::place_top_left($outer_w, self::RING_W, $ring_x, 0), null, self::RING_COLOR);
                $children[] = GComps_Factory::get_rect_def(GComp_Geom::place_top_left($outer_w, self::RING_W, $ring_x, $top + self::STILL_H), null, self::RING_COLOR);
                $children[] = GComps_Factory::get_rect_def(GComp_Geom::place_top_left(self::RING_W, $outer_h, $ring_x, 0), null, self::RING_COLOR);
                $children[] = GComps_Factory::get_rect_def(GComp_Geom::place_top_left(self::RING_W, $outer_h, $x + self::STILL_W, 0), null, self::RING_COLOR);
            }

            // the stub: a dark frame with the icon of the media library, the image of the episode covers it
            $children[] = GComps_Factory::get_rect_def(GComp_Geom::place_top_left(self::STILL_W, self::STILL_H, $x, $top), null, self::NO_PHOTO_COLOR);
            if ($episode['poster'] === '') {
                $children[] = GComps_Factory::get_image_def(GComp_Geom::place_top_left(self::STUB_SIZE, self::STUB_SIZE,
                    $x + (self::STILL_W - self::STUB_SIZE) / 2, $top + (self::STILL_H - self::STUB_SIZE) / 2), null, self::STUB_URL, true);
            } else {
                $children[] = GComps_Factory::get_image_def(GComp_Geom::place_top_left(self::STILL_W, self::STILL_H, $x, $top), null,
                    $episode['poster'], true, true);
            }

            if ($episode['watched']) {
                // the top left corner of the image
                $mark_x = $x + self::MARK_INSET;
                $mark_y = $top + self::MARK_INSET;
                // the eye on a round dark plate (img/card_mark_circle_44.png: black, opacity 0xB0)
                $children[] = GComps_Factory::get_image_def(GComp_Geom::place_top_left(self::MARK_SIZE, self::MARK_SIZE, $mark_x, $mark_y), null,
                    get_image_path('card_mark_circle_44.png'), true);
                $eye_pad = (self::MARK_SIZE - self::MARK_ICON) / 2;
                $children[] = GComps_Factory::get_image_def(GComp_Geom::place_top_left(self::MARK_ICON, self::MARK_ICON, $mark_x + $eye_pad, $mark_y + $eye_pad), null,
                    get_image_path('eye_show.png'), true);
            } else if ($episode['share'] > 0) {
                $bar_y = $top + self::STILL_H - self::BAR_H;
                $done = max(4, (int)(self::STILL_W * min(1, $episode['share'])));
                $children[] = GComps_Factory::get_rect_def(GComp_Geom::place_top_left(self::STILL_W, self::BAR_H, $x, $bar_y), null, self::BAR_REST_COLOR);
                $children[] = GComps_Factory::get_rect_def(GComp_Geom::place_top_left($done, self::BAR_H, $x, $bar_y), null, self::BAR_DONE_COLOR);
            }

            $title_y = $top + self::STILL_H + self::RING_W + 10;
            $children[] = self::make_label($episode['title'], $x, $title_y, self::STILL_W, self::TEXT1_COLOR, self::CELL_TITLE_SIZE);
            if ($episode['line'] !== '') {
                $children[] = self::make_label($episode['line'], $x, $title_y + self::CELL_TITLE_SIZE + 10, self::STILL_W,
                    self::TEXT2_COLOR, self::CELL_LINE_SIZE);
            }
        }

        $defs[] = GComps_Factory::get_panel_def('episodes', GComp_Geom::place_top_left(1920, 1080 - self::ROW_Y + self::RING_W, 0, self::ROW_Y - self::RING_W),
            null, $children);
    }

    /**
     * A plate with round corners: three rects that do not overlap (a translucent colour must not add up) and the
     * quarters of a circle image in the corners, each quarter cut by a panel of r x r. A box of 2r x 2r is the circle
     *
     * @param array $defs
     * @param int $x
     * @param int $y
     * @param int $w at least 2 * $radius
     * @param int $h at least 2 * $radius
     * @param int $radius 12, the radius of the card_circle_* images
     * @param bool $accent the accent colour, else the surface one
     * @return void
     */
    protected static function add_plate(&$defs, $x, $y, $w, $h, $radius, $accent)
    {
        $color = $accent ? self::ACCENT_COLOR : self::SURFACE_COLOR;
        $circle = get_image_path('card_circle_' . ($accent ? 'accent' : 'surface') . "_$radius.png");
        $d = 2 * $radius;

        if ($w > $d) {
            $defs[] = GComps_Factory::get_rect_def(GComp_Geom::place_top_left($w - $d, $h, $x + $radius, $y), null, $color);
        }
        if ($h > $d) {
            $defs[] = GComps_Factory::get_rect_def(GComp_Geom::place_top_left($radius, $h - $d, $x, $y + $radius), null, $color);
            $defs[] = GComps_Factory::get_rect_def(GComp_Geom::place_top_left($radius, $h - $d, $x + $w - $radius, $y + $radius), null, $color);
        }

        foreach (array(array(0, 0), array(1, 0), array(0, 1), array(1, 1)) as $corner) {
            list($right, $bottom) = $corner;
            $image = GComps_Factory::get_image_def(GComp_Geom::place_top_left($d, $d, -$right * $radius, -$bottom * $radius), null, $circle);
            $defs[] = GComps_Factory::get_panel_def(null,
                GComp_Geom::place_top_left($radius, $radius, $x + $right * ($w - $radius), $y + $bottom * ($h - $radius)), null, array($image));
        }
    }

    /**
     * One line, a long text is cut with an ellipsis
     *
     * @param string $text
     * @param int $x
     * @param int $y
     * @param int $width
     * @param string $color
     * @param int $font_size
     * @return array
     */
    protected static function make_label($text, $x, $y, $width, $color, $font_size)
    {
        return GComps_Factory::label(GComp_Geom::place_top_left($width, $font_size + 12, $x, $y), null,
            $text, 1, $color, $font_size, null, array('fit' => GCOMP_TEXT_FIT_APPEND_ELLIPSIS));
    }

    /**
     * One line in the middle of a box
     *
     * @param string $text
     * @param int $x
     * @param int $y
     * @param int $width
     * @param int $height
     * @param string $color
     * @param int $font_size
     * @param int $halign
     * @return array
     */
    protected static function make_centered_label($text, $x, $y, $width, $height, $color, $font_size, $halign = HALIGN_CENTER)
    {
        return GComps_Factory::label(GComp_Geom::place_top_left($width, $height, $x, $y), null,
            $text, 1, $color, $font_size, null, array('halign' => $halign, 'valign' => VALIGN_CENTER, 'fit' => GCOMP_TEXT_FIT_APPEND_ELLIPSIS));
    }
}
