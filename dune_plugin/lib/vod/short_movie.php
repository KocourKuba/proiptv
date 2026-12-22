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

class Short_Movie
{
    /**
     * @var string
     */
    public $id;

    /**
     * @var string
     */
    public $name;

    /**
     * @var string
     */
    public $poster_url;

    /**
     * @var string
     */
    public $big_poster_url;

    /**
     * @var string
     */
    public $info;

    /**
     * The provider no longer returns the movie of a local group (the history, the favorites, the play list):
     * its tile is a stub that can only be deleted
     *
     * @var bool
     */
    public $unavailable = false;

    /**
     * @param string $id
     * @param string $name
     * @param string $poster_url
     * @param string $info
     */
    public function __construct($id, $name, $poster_url, $info = '')
    {
        if (is_null($id)) {
            hd_debug_print('id is null');
            return;
        }

        $this->id = (string)$id;
        $this->name = (string)$name;
        $this->poster_url = (string)$poster_url;
        $this->info = $info;
    }

    /**
     * Movie info for the details: the name and the lines of the known values, an empty value has no line
     *
     * @param string $name
     * @param string $year
     * @param string $country
     * @param string $genre
     * @param string|float $rating 0 - no rating
     * @return string
     */
    public static function make_info($name, $year = '', $country = '', $genre = '', $rating = '')
    {
        $lines = array($name);
        $values = array(
            'vod_screen_movie_year__1' => $year,
            'vod_screen_movie_country__1' => $country,
            'vod_screen_movie_genre__1' => $genre,
            'vod_screen_movie_rating__1' => is_numeric($rating) && (float)$rating == 0 ? '' : $rating,
        );

        foreach ($values as $key => $value) {
            $value = trim((string)$value);
            if ($value !== '') {
                // glued lines, translated by the plugin
                $lines[] = TR::load($key, $value);
            }
        }

        return implode('|', $lines);
    }
}
