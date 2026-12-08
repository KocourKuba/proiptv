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

// Config for embeddable plugin folders
// Colors represented in RGBA format for best view in IDE

class PaneParams
{
	const dx						    = 0;
	const dy						    = 0;
	const width					        = 1920;
	const height					    = 1080;
	const info_dx					    = 100;
	const info_dy					    = 40;
    const pane_width                    = 1790;
    const pane_height                   = 640;
	// up to where the video becomes visible through the mask (user's choice): the window starts at 1920 - vod_width = 800,
	// img/mask.png (1280 px wide, scaled to vod_width) is darker than alpha 200 up to x ~985. The shell puts the info
	// ~30 px right of info_dx
	const info_width				    = 855;
	const info_height				    = 640;
	const vod_width				        = 1120;
	const vod_height				    = 630;
	const vod_bg_url				    = '/bg.jpg';
	const vod_mask_url		    	    = '/mask.png';
    const ch_num_font_color	    	    = '#EFAA16FF';
	const ch_num_font_size	    	    = 50; # size in pt
	const ch_title_font_color		    = '#EFAA16FF';
	const ch_title_font_size		    = 56; # size in pt
	const prog_title_font_color		    = '#FFFFD0FF';
	const prog_title_font_size		    = 38; # size in pt
	const prog_item_font_color		    = '#AFAFA0FF';
	const prog_item_font_size		    = 28; # size in pt
	const prog_item_height			    = 60;
    const separator_line_color		    = '#1919BE9F';
    const fav_btn_width      		    = 52;
    const fav_btn_height      		    = 50;
    const fav_btn_font_size 		    = 26; # size in pt
    const fav_btn_font_color	    	= '#E0E0E0FF';
    const fav_btn_disabled_font_color	= '#808080FF';
    const fav_button_red                = 'gui_skin://special_icons/controls_button_red.aai';
    const fav_button_green              = 'gui_skin://special_icons/controls_button_green.aai';
    const fav_button_yellow             = 'gui_skin://special_icons/controls_button_yellow.aai';
    const fav_button_blue               = 'gui_skin://special_icons/controls_button_blue.aai';

    public static $ch_num_pos = array(
            0 => array('x' => 725,  'y' => 520), // bottom left
            1 => array('x' => 690,  'y' => 0),   // top left
            2 => array('x' => 1670, 'y' => 0),   // top right
            3 => array('x' => 1670, 'y' => 520), // bottom right
        );
}

class RowsParams
{
	const dx						= 0;
	const full_width			    = 1920;
    const width	        		    = 1800;
    const inactive_width	        = 1394;
	const left_padding				= 90;
	const inactive_left_padding		= 100;
	const right_padding				= 120;
    const hfactor                   = 1.0;
    const vfactor                   = 0.0;
    const vend_min_offset           = 50;
	const fade_icon_mix_color		= 0;
	const fade_icon_mix_alpha		= 170; # 0-255
	const lite_fade_icon_mix_alpha	= 128; # 0-255
	const fade_caption_color		= '#808080FF';
}

class TitleRowsParams
{
	const width						= 1920;
	const height					= 80;
	const font_size					= 35; # size in pt
	const left_padding				= 115;
	const fade_color				= '#606060FF';
	const lite_fade_color			= '#808080FF';
	const def_caption_color			= '#FFFFE0FF';
    const fav_caption_color		    = '#EFAA16FF';
	const history_caption_color		= '#19BE199F';
}

class RowsItemsParams
{
    const def_caption_dy			= 0;
    const sel_caption_dy			= 5;
    const inactive_caption_dy		= 0;
    const caption_max_num_lines		= 2;
    const caption_line_spacing		= 0;
    const inactive_caption_color	= '#00000000';
    const def_caption_color			= '#AFAFA0FF';
    const sel_caption_color			= '#FFFFE0FF';
    const def_icon_dx               = 0;
    const def_icon_dy               = 5;
    const sel_zoom_delta            = 15;
    const sel_icon_dx               = 5;
    const sel_icon_dy               = 0;
    const inactive_icon_dx          = 0;
    const inactive_icon_dy          = 0;
    const fav_sticker_icon_url		= 'fav_on.png';
    // the heart is drawn up to the edges of its image, the icon of the favorites sticker is smaller than the others
    const fav_sticker_fav_icon_size	= 28;
    const fav_sticker_bg_width		= 40;
    const fav_sticker_bg_height		= 40;
    const fav_sticker_icon_width	= 36;
    const fav_sticker_icon_height	= 36;
    const fav_sticker_bg_color		= '#40404080';
    const fav_sticker_logo_bg_color	= '#FFFFFFFF';
    // as the watched part of the media library posters (Starnet_Vod_Movie_List_Screen::PROGRESS_*_COLOR)
    const view_total_color	        = '#404040FF';
    const view_viewed_color	        = '#3CB043FF';
    const view_progress_height      = 10;
    const icon_prop 				= 0.6;
    const icon_prop_sq 				= 1;
    const vgravity                  = -0.5;
    const vgravity_sq               = 0.5;
    const icon_loading_url			= 'loading.png';
    const icon_loading_url_sq		= 'loading_square.png';
    const icon_loading_failed_url	= 'unset.png';
    const icon_loading_failed_url_sq = 'unset_square.png';
}

class RowsItemsParams5 extends RowsItemsParams
{
    const items_in_row              = 5;
    const caption_font_size			= 28; # size in pt
    const icon_width				= 260;
    const icon_width_inactive       = 260;
}

class RowsItemsParams6 extends RowsItemsParams
{
    const items_in_row              = 6;
    const caption_font_size			= 26; # size in pt
    const icon_width				= 200;
    const icon_width_inactive       = 200;
}

class RowsItemsParams7 extends RowsItemsParams
{
    const items_in_row              = 7;
    const caption_font_size			= 24; # size in pt
    const icon_width				= 180;
    const icon_width_inactive       = 180;
}

class RowsItemsParams5n extends RowsItemsParams5
{
    const def_caption_color			= self::inactive_caption_color;
    const sel_caption_color			= self::inactive_caption_color;
    const icon_width				= 330;
}

class RowsItemsParams6n extends RowsItemsParams6
{
    const def_caption_color			= self::inactive_caption_color;
    const sel_caption_color			= self::inactive_caption_color;
    const icon_width				= 270;
}

class RowsItemsParams7n extends RowsItemsParams7
{
    const def_caption_color			= self::inactive_caption_color;
    const sel_caption_color			= self::inactive_caption_color;
    const icon_width				= 230;
}
