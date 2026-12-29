### Version 10.0.2080
- Media library, NewUI: the only movie found by a search (from Play in apps too) opened without a play button; the regular movie card opens now.
- Mir Kino is removed: the provider and its media library are no longer supported.
- Allway TV is removed: the provider no longer works, another website opens at its address.
- Korona, Pik TV, ReflexTV and 101film are removed: their websites and servers do not respond.
- Providers: outdated website links updated (VivaMax, Shara TV, OTTClub and others).

### Version 10.0.2077
- ATV app, r25 and newer: playlists (and the playlist file in the provider settings), link list files, XMLTV source lists, backups, category icons and backgrounds open from SMB network folders, backups and exported lists are saved to them; NFS folders are not available there.
- ATV app: XMLTV EPG is indexed by the native indexer like on Dune boxes, faster, and sources over 2 Gb are read in full; "Media info" in the media library and the ffmpeg stream analysis in the EPG info window are available.
- Media libraries, firmware r25 and newer: the playlist refresh item in the menu of a media library tab shows the full library name with the provider.
- Media library: the new "Media library categories" menu item hides, shows and reorders the categories, separately for each category view (TV Team: only the genres); like "Edit categories" in TV, OK marks categories to move or hide them together, hidden ones stay in place marked with an eye.
- Media library: a movie removed by the provider stayed in the viewing history as an empty tile that could not be opened or deleted, and vanished from favorites; it now shows as "Movie unavailable" and can be deleted.
- Media libraries, firmware r25 and newer: when the "Media libraries" top menu item was added or removed, empty settings in the items of other plugins could get damaged.
- TV, classic view: the category icon is changed and reset from the menu of the categories screen, for any category; the categories editor no longer has these items.
- TV: "Edit categories" opens as a dialog like the playlist choice: hidden categories stay in their places marked with an eye and come back there when shown again, protected ones are marked with a key, OK marks categories to move, hide or protect them together.
- TV: "Edit channels" opens as the same dialog; RED switches moving by one step or by a page, PLAY plays the channel and the dialog comes back after it; in "All channels" channels are not moved.
- Dialog lists: the key hints show arrows and the POP UP key instead of words; on firmware r22 they were cut at the right edge and the page number was not seen.
- Providers: a playlist file from a network folder chosen in the provider settings did not load after a reboot until the folder was mounted; the plugin now mounts it itself, like for regular file playlists.
- XMLTV sources: importing an exported list added broken copies of sources whose name is the same as the link.
- Mir Kino: on some boxes movies did not play, the server gave a 15-second promo clip instead of the movie.

### Version 10.0.2064
- Media libraries, firmware r25 and newer: "Show settings" moved from the menu of the TV tab to the menu of the media library tabs.
- Media library, firmware r25 and newer: the movie card has a "Trailer" button when the media library gives a trailer (TV Team, Torrent TV).
- TV Team: the media library is supported, at the first opening it asks for a one-time code from the personal account; firmware before r25 shows its posters too, a native webp -> jpg converter is added (not the ATV app).
- Media libraries, firmware r25 and newer: a renamed playlist kept its old name on the media library tab of the top menu.
- Folder window, firmware before r25: choosing a backup file restored nothing, and OK on a file while saving settings or adding playlists from a folder closed the window.
- Plugin settings opened from Setup > Applications did not ask the settings password, and right after the plugins were restarted did not save changes.
- Media library, firmware and the ATV app before r25: with 'Save movie to Recent' on, starting a movie restarted the shell; the setting is now only on r25 and newer.
- Mir Kino: the media library did not open, the server refused the plugin's login.

### Version 10.0.2054
- Playlists: the playlist choice opens as a dialog with key hints, a popup menu and pages (P+/P−); the active playlist has a check mark, LEFT/RIGHT move a playlist.
- ProIPTV media libraries (classic view): the media library choice opens as a dialog like the playlists.
- TV, classic view: the new interface setting "Show all Media Libraries" adds the All Media Libraries category.
- Interface settings: "Show ProIPTV media libraries as a separate application" is renamed to "Show Media Libraries as an icon".
- EPG: the JSON and XMLTV source lists open as a dialog, the priority of a source is its position in the list.
- Media library: the search history and filters open as dialogs, saved filters have readable names.
- Media library: Filters and Search left the category list, the green and yellow keys and the menu open them.
- Search in media libraries: has its own search history, a repeated query shows the earlier result at once.
- TV: the channel search result is a list with channel icons.
- TV: for a channel in favorites the blue key item says Remove from favorites.
- TV, NewUI: the blue key in the Changed channels row removes the channel from the row, the menu has Delete and Clear Changed.
- NewUI: the yellow key in TV categories opens the channel search, key hints are icons on dark plates, menus show colour key items with their icons.
- NewUI: the TV info text is wider, the 'Continue watching' progress bar is green.
- Dialog lists: pages also turn past the first or the last row, icons and notes are aligned with the name.
- Plugin menu: "Save settings" and "Restore settings" replace the backup screen and offer the folder used last time.
- Download errors show the HTTP code with its meaning, e.g. 'HTTP error: 404 Not Found'.
- Sending the log: a failed upload shows the reason.
- EPG descriptions: the parsing rules are checked for an update once a day instead of at every start.
- XMLTV: the Iptvx.One and Iptvx.One (Lite) presets are removed.
- Mir Kino: the server (Russia, Europe, Europe Cloudflare) can be chosen.
- Media library, firmware r25 and newer: the movie info looks like the series card, posters show watched and favorite marks.
- Media library, firmware r25 and newer: new movie and series card with seasons and a row of episodes, the blue key toggles favorites.
- Media library, firmware r25 and newer: the menus have View, Favorites, Filters and Search for remotes without colour keys.
- Media libraries, firmware r25 and newer: the media library tabs moved from the TV section to a separate "Media Libraries" top menu item (turned off by "Show Media Libraries in the menu" in the NewUI settings), it holds all libraries of "Show settings"; the playlist choice and reload are in the menu of the TV category list.
- TV, classic view: after a plugin server restart the category list and its menu were empty, channel lists, favorites and history stayed empty and the player got no channel info.
- XMLTV: a source could be downloaded again for nothing when several sources were indexed at once.
- Media library: a movie that failed to load closed the plugin with 'Application error'.
- After a failed playlist load the log filled with errors.
- Image library: an already unpacked icon pack was unpacked again at every opening.
- NewUI: a program title with '┊' or emoji was missing from the channel info.
- NewUI, firmware before r25: the playlist items are back in the category list menu.
- NewUI: the category list menu no longer waits for the provider's account server.
- Network folders: the SMB search on Android firmware found nothing, the error and login of one share were passed to the next.
- Upgrade from 6.x: playlist logins, passwords and settings were lost.
- Playlists: a channel without a supported link gave its attributes to the next channel, attributes in single quotes are read.
- Playback parameters: a parameter was lost when another one had the same value, a User-Agent with a comma broke the stream headers, the #EXTVLCOPT user agent dropped the Referer.
- The channel User-Agent from #EXTHTTP replaces the playlist one.
- After background EPG indexing the playing channel got the program of a wrong day.
- Media library history: a series could show the wrong episode and position, PLAY gave an error instead of playback.
- Media library search: D on 'New search' added a query that could not be deleted, an empty search is no longer saved, after 'Nothing found' or a search error the search history did not come back.
- Texts with emoji broke groups and settings, texts with '&' or '<' broke the channel and movie info, the media info and messages.
- NewUI: channels of a group with ':' or ';' in its name could not be used, CLEAR on the Favorites header deleted the favorites without a question, the blue key on a header added an empty channel to favorites, a renamed group kept its old name.
- An empty channel list could not be left with RETURN.
- TV history: channels without EPG were not shown, adding to favorites switched them twice.
- Playlist settings of an inactive playlist changed the active one (also its channel icon sources), leaving them or the provider and interface settings reloaded the TV playlist for nothing, switching common favorites there copied favorites into the active playlist.
- Media libraries: a library that failed to load broke the libraries opened before it, a library opened from the media libraries dialog could miss updates of its lists.
- 'ProIPTV media libraries': 'Refresh media library playlist' reloaded the TV playlist.
- M3U media library, classic view: the search results repeated endlessly while scrolling.
- M3U media library: after a plugin server restart categories and saved searches were empty.
- Search in all media libraries: after a view change the focus left the movie.
- XMLTV and JSON EPG: programs without an end time broke the program of the day, an EPG server that did not answer at start lost its selected sources.
- JSON EPG: the id mapping of one source changed the id asked from the next one, a failed load of the EPG server channel list was not retried.
- XMLTV: channels with '&amp;' or '&apos;' in the id had no EPG, sources starting with a BOM, spaces or '<!DOCTYPE' were rejected, channels with ids like '7' and '007' got mixed programs, on Android TV a source over 2 Gb lost its last channel.
- XMLTV: an indexing error or an interrupted indexing could leave the EPG empty, the same source could be indexed twice at once, while channels were indexed the EPG said 'no EPG' and did not appear afterwards.
- Providers: special characters in the password broke the requests, OAuth providers did not log in again after a failed token refresh, after new access data the account info and servers of the old account were shown, a server change refused by the provider showed no error.
- Changed channels: a removed channel back in the playlist stayed hidden.
- Deleting a playlist could delete the data of another playlist.
- 'Hide SD channels': a second SD copy of a channel was not hidden.
- Settings password: '1e1' and '10' were accepted as the same password.
- NewUI settings: square icons were shown as on while they were off, the icon of channels without an icon did not follow the change. Download settings: the default cache time of 4 hours was missing from the list.
- Media info: the dialog could show the output of a background check.
- Sending the log: the settings archive stayed in the temporary folder and sent the databases of deleted playlists again.
- A stored 0 of a plugin parameter was replaced by its default value.
- Long texts in dialogs were wrapped wrongly.
- EPG descriptions: '&lt;' was shown as "<'>", names starting with 'Донат' cut the description.
- Copying the history to a full or read-only folder stopped the plugin, exporting the list of playlists or XMLTV sources there showed no error.
- Sleep timer, Android firmware: the box did not go to standby.
- EPG progress bar: a program with zero duration caused an error.
- NewUI: the TV pane and media libraries (firmware r25 and newer) could keep their old look after a plugin update.
- Folder selection: an empty folder can be chosen from inside it.
- NewUI: 'Edit channels' and 'Hide channel' are hidden for special rows.
- Edit channels: channels restored from the hidden list did not appear after leaving the editor.
- Playback from favorites starts in the favorites list of the player.
- Media library: the position of movies with ':' in the id was not restored.
- Playlist load errors: an empty 'Direct URL' gives a clear error.
- Providers: a provider disabled on the server or a missing provider list (the server did not answer at the first start) stopped the plugin.
- Media library, firmware r25 and newer: after a plugin restart the movie list in the rows view could request rows endlessly and the keys on the posters did nothing.
- Adding an account with an existing name overwrote the existing playlist.
- Import of playlists: a password with ':' was cut.
- TorrentTV: the media library hung when the image servers did not answer.
- Edem: the export lost the subdomain, the playlist template is loaded from ru.epg.one (mirror cdn.epg.one), a media library server error is shown.
- Mir Kino: playback failed after the token was revoked, the movie length was shown as '0h 04m'.
- Cbilling: fixed media library links, movies without a file and the year filter.
- JSON EPG: the closed iptvx.one source (1cent, Glanz, IPTV Play, Nasharu TV, Satq TV) is removed.
- iptvonline: fixed the empty search, paging of a new search and the empty server.
- Sharaclub: payment QR codes piled up in the temporary folder.
- Sharaclub, TVClub, Vidok, TV Team: a server change refused by the provider was still used.
- Korona: the token expired at once when the answer had no lifetime.

### Version 10.0.2004
- A playlist from a network folder (SMB/NFS, Dune boxes) loads after a reboot as well: the plugin mounts the share itself and stores no passwords. Such playlists added earlier have to be added again.
- Plugin settings: new 'NewUI interface settings' screen with 'Enable NewUI support' and, on r25 and newer, 'Show all media libraries' and 'Full movie info'. These settings are now shared by all playlists, the 'VOD settings' screen is removed, the old values have to be set again.
- 'ProIPTV media libraries': new menu item 'Search in media libraries' searches all selected libraries and shows the results in one list. The search window can be cancelled, further results load while scrolling.
- Media library: the Play key in the movie list, favorites and catalog starts the movie at once from the saved position, a series from the last or next episode.
- Media library: new 'Save movie to Recent' setting (off by default). Watched movies go to the box's 'Recent' section, all episodes of a series as one item.
- Playlists: 'Assign shortcut button (0-9)' lists all keys with the names of their playlists. A key that is already used can be reassigned after confirming the replacement.
- The request cache is cleared when the media library is reloaded and when the provider login, password or token changes.
- Playlist and media library load errors show the HTTP code instead of 'Error code: 0' (or that the server answer was not accepted or the request was not sent), and the reason of a connection failure is written to the log.
- Cbilling, Antifriz, Sharavoz, Sharavoz.Pro: the media library shows categories without nested genres and with movie counts. The popup menu switches the list to genres. Sharavoz shows movies from new to old, then series, and episode titles in the episode list.
- TorrentTV: media library menu items renamed to 'View: Genre', 'View: Category', 'View: Collections', the filter's 'Type' field renamed to 'Category'.
- Firmware r25 and newer: choosing a file or a folder (playlist, playlist and XMLTV source lists, backup, export, history and EPG cache folders) opens the firmware's file dialog with the favorite folders and, on Dune boxes, the SMB/NFS network folders. Android TV offers only the local storages. For the history and EPG cache folders a window with 'Select folder' and 'Reset to default' opens first. Choosing an image works as before.
- Media library, firmware r25 and newer: the TV section has a row of tabs above the channel rows, as in the 'Applications' section: the channels tab named after the active playlist and 'Media Library' (the library of that playlist). With 'Show all media libraries' on, they are followed by the other libraries selected in the show settings (blue key), named after their playlists, in the order of these settings. A playlist without a library leaves only the channels tab. The strip updates at once after a playlist or settings change. At start only the active playlist's catalog is loaded, the others load when first selected in the strip, a catalog viewed in the strip is refreshed at the next start.
- The media library in the strip opens as a catalog: the list of rows on the left (no wider than a third of the screen, long titles use a smaller font), rows of posters for categories, favorites, history and the movie list, and the info of the selected movie with its viewing progress on top. The 'Show all' tile at the end of a row or ENTER on the row title opens the whole row. The search (yellow key or menu) and the filter show their results in rows. With all libraries shown and more than one selected, the menu has 'Search in all media libraries': the result is shown as a catalog with a row per library and its number of found movies, 'Show all' opens the full search of that library. The red key toggles a compact view without the poster, movie lists included. The blue key adds to or removes from favorites, the green key opens the filter, CLEAR removes a movie from the history or favorites. M3U libraries are supported too.
- NewUI, firmware r25 and newer: a media library search from another plugin (Play in apps, e.g. Melange) shows the found movies in the NewUI view, as a catalog with a row per media library. The search from the 'ProIPTV media libraries' menu keeps the classic list.
- Media library, firmware r25 and newer: new movie card, as in the firmware's movie library: poster, 'Watch', 'Seasons'/'Series', 'Favorites' and the movie info. 'Watch' starts a movie at once or continues a series from the last episode. When a movie has a choice of quality or audio, 'Select: <current value>' below 'Watch' opens the choice menu, and 'Watch' and the episodes of the list play with the chosen value (or the default one).
- NewUI, firmware r25 and newer: 'Reload playlist' and 'Select or Add Playlist' moved from the TV pane menu to the strip menu and the 'TV' tab menu (when ProIPTV is the TV supplier), so the playlist can be changed from a library without channels too (e.g. Mir Kino). With all media libraries shown, the strip menu also has 'Show settings'. The media library reload moved there from the catalog menu too, as 'Refresh media library playlist' (with the library name for the libraries of other playlists: 'Refresh media library playlist: Edem'). On media libraries it replaces the IPTV playlist reload. The media libraries of other playlists have no 'Select or Add Playlist' item either. The playlist reload item (in the classic menus too) is now 'Refresh IPTV playlist' and has the refresh icon, like the media library reload, instead of the provider logo.
- NewUI, firmware r25: the end of background EPG indexing no longer restarts the main screen of the TV section.
- The end of background EPG indexing no longer presses remote control keys, which could reach another screen or application. The plugin screens, the TV section and playback pick up the new EPG and picons by themselves.
- Media library, firmware r25 and newer: after a view switch the movie info could keep the layout of the other view.
- Media library in the strip, firmware r25 and newer: the view switched with the red key in a 'Show all' list or in the search results of all media libraries was not applied to the catalog: after going back the catalog kept the previous view.
- Media library in the strip, firmware r25 and newer: after switching the category view ('View: Genre', 'View: Category', 'View: Collections' of TorrentTV), choosing another VOD playlist or refreshing the library the list of rows on the left stayed the same.
- Media library in the strip, firmware r25 and newer: 'Delete' (and CLEAR) on a movie of the history row, clearing the history, adding to or removing from favorites did not update the catalog rows. The same happened after watching a movie and after changing the favorites on other screens (the movie card, the 'Show all' lists, the search, the history): the history and favorites rows were not updated, and the first movie of the history or favorites did not add its row. The favorite mark on movies in the category rows did not appear or disappear, and the info and poster could belong to another movie.
- NewUI: the channel rows find picons by tvg-name like the classic list. Before, such channels had no icon and slowed down building the rows.
- XMLTV sources list: after editing or adding a source the cursor could jump to another source, and that one was downloaded and indexed instead of the edited one. The source is downloaded again only when its URL changes, not after a new name or cache time.
- After a failed playlist load the watch history no longer fills the log with errors.
- A playlist that failed to load is no longer downloaded a second time right away, the TV section keeps its (empty) pane, and the end of background EPG indexing no longer shows the playlist load error.
- Mir Kino: after a failed server request the media library no longer stays empty until it is reloaded, the categories are requested again.
- A playlist without IPTV channels (e.g. Mir Kino) no longer has a stray ' - ' in its title.
- Media library: the movie title is no longer repeated in brackets when the original title is the same.
- The palette fix failed on firmware r25 with the Air, Silver and Black skins. Now the skin is copied to the custom skin and its view settings are kept.
- 'Send log to developer': the archive no longer has duplicate logs or names starting with '/'.
- EPG descriptions in the new formats of some sources are parsed again: the duration ('Прод.: 1 час 20 минут', 'Прод. ▪ 1 h 45 min') and the Kinorium rating no longer stay in the text, the season and episode ('сз. 1 ▪ с. 3', '5-я серия - "Title"', 'Сезон: 1, Серия: 10') go to the episode title instead of the genre or the text, 'Год: 2 сезона, 2011 — 2013' gives the year, 'Реж:' and 'Вед:' fill the director and the presenter. Also parsed: 'Title, Серия 5, 16+' (the episode title), 'Год выпуска:' (the year), 'Жанр:' without a space (the genre), the durations 'Продолж. ▪ 01:58:36', 'Прод. ▪ 1ч 11м' and '▪ 1h 25m ▪' and the 'Неизвестно' country are removed. The country, year and genre at the end of a description ('Вед: Name. Россия, 2026, информационная', epg.one and similar sources) no longer stay in the presenter, director or actors and fill their own fields; 'Ведущ.:' fills the presenter. Installed plugins get the update from the server.
- Media library (M3U, SharaClub, Glanz, IPStream): a category with '_' in its name opened other movies or an empty list.
- Cbilling: TV channels did not play when no server was selected in the provider settings.
- After changing the playlist (e.g. a new key or password of the provider) the channel list stayed empty or kept the old channels: the new playlist was downloaded, but the channels were not rebuilt from it.

### Version 9.1.1970
- NewUI: (Fix by author Melange) the TV tab no longer loses channel information after a search from Play in apps or after opening 'ProIPTV media libraries'. These launches closed the TV playlist database, while the plugin still considered the channels loaded, so the channel rows and the channel info came out empty.

### Version 9.1.1966
- Torrent TV: login no longer fails when the login or password contains + ? / & = or a space. They are now percent-encoded in the auth request, a '+' was read by the server as a space and '&' cut the password.

### Version 9.1.1962
- Media library, firmware r25 and newer: the new view of the movie list in a media library opened from the 'ProIPTV media libraries' icon showed a wrong title (for example 'Серия 19') instead of the movie info. The info of the selected movie was requested from the media library of the active playlist instead of its own.
- Media library: the view of the movie list chosen by the red key is remembered for the playlist of the media library, not for the active TV playlist. The new view of a media library opened from the 'ProIPTV media libraries' icon depends only on its own settings.

### Version 9.1.1958
- Plugin update (firmware r24 and newer): fixed the 'Application error' message shown before the update dialog when a new plugin version is found. The 'Disable plugin update' option works again: when it is on, the found new version is skipped.

### Version 9.1.1956
- Media library search: when only one movie is found, its movie screen opens at once instead of a list with one movie. When nothing is found, a 'Nothing found' message is shown instead of an empty list.
- TorrentTV: the media library search now uses the same search as the TorrentTV app. The best matches are shown first, and a query of several words finds the films with the whole phrase instead of films with any of the words. The found films are shown page by page.
- TorrentTV: a genre category of the media library and a filter by genre only no longer show films that cannot be played (films without video files).
- TorrentTV: the category list of the media library can also be switched to collections ("Best foreign", "Made in the USSR", "Marvel Cinematic Universe" and others, as in the TorrentTV app). The collections of films, serials and animation are marked with the section name.
- Media library (M3U): fixed parsing of the movie titles. A title with '/' or brackets is no longer cut, movies without a country (101film, Smile TV, OnlineOTT TV, RU TV) and without an original title (Fox TV, Ping TV) are parsed, a country with brackets for RU TV, movies with dots or an age after the year for VipLime, titles with brackets before the year for Yosso. 2TV: titles without a space before '|' are parsed. Non-breaking spaces are trimmed from the titles, the movie page shows the age (VipLime).
- Integration with the Play in apps plugin: a movie can be searched in the media library of the plugin from Play in apps. The movie is searched by its title, and by the original title only if nothing is found by the title.
- The media library is loaded separately from the TV playlist, only when it is opened: the TV playlist loads faster (no media library requests of the provider, for example TorrentTV), and opening the media library from its own icon or a search from Play in apps no longer loads the TV playlist.
- Auto resume continues a movie of the media library again. The playlist of the movie was not remembered, so if TV was last watched in another playlist the resume opened the TV groups instead of the movie. For M3U media libraries and SharaClub, Glanz, IPStream the movie was not found after a reboot because their movie list was loaded only when the media library was opened, so a TV channel was started instead.
- The media library screens remember their playlist: a movie is resumed, played and saved to the viewing history of its own playlist even if another playlist was selected since.
- New 'ProIPTV media libraries' application icon (enabled in the plugin interface settings): the list of all playlists and providers with a media library. The selected media library is opened without changing the active TV playlist and uses the settings of its own playlist: the default domain and server of the provider, the user agent and the dune params of the playback.
- 'ProIPTV media libraries' screen: the blue key opens the show settings, where any media library can be hidden and the order of the media libraries can be changed. All media libraries are shown by default, a media library of a new playlist is added at the end.
- The 'Show VOD as a separate application' setting and its application icon are removed: the media library of any playlist is opened from the 'ProIPTV media libraries' icon.
- Search from Play in apps in several media libraries: if more than one playlist has a media library, a dialog shows the media libraries to search in, the list of them can be changed (the selection is remembered). The movies found in all of them are shown in one list, the media library of a movie is shown in its info. A movie is played and saved to the viewing history of its own playlist, the active TV playlist is not changed.
- Media library screens: the poster in the movie details is smaller, so a long movie info is no longer cut at the bottom of the screen.
- Media library: the movie details no longer show empty lines. A year, country, genre or rating that the provider does not give is not shown (for example, the empty 'Rating' of Edem).
- Media library search of CBilling, iptvonline, Korona and TorrentTV: the results are cached like the other media library requests, a repeated search does not ask the provider again until the cache time ends.
- Media library, firmware r25 and newer: a new view of the movie list, as in the firmware's own movie lists: rows of posters under the info of the selected movie (title, original title, year, country, genres, age, length, rating, cast and description) drawn over its poster. The views are switched by the red key or the popup menu. The next movies are loaded when the last rows are reached. The view is enabled on the new 'VOD settings' screen of the playlist interface settings (off by default). The full movie info is loaded only if 'Load full movie info' is on there (off by default, it can be a provider request per movie), otherwise the info of the movie list is shown. M3U media libraries have no such option, they have no more info than the movie list.

### Version 9.1.1938
- Adding or editing a provider that is not the active playlist no longer breaks the active one. The new provider's login token was saved to the active playlist, which then failed to load (for example, adding TorrentTV while TV Team was active), and adding a provider no longer reloads the active playlist needlessly.
- Updated playlist mirror (EU) for Uspeh

### Version 9.1.1934
- The channel icons source and the channel count settings are moved to the new 'Category settings' screen of the interface settings. The former 'Icon and category settings' screen is renamed to 'Show Icon settings'.
- The 'Category settings' screen has a new option 'Hide "All channels" in the player' (off by default). When it is on, the channel list of the TV player has no 'All channels' group, and a channel started from the 'All channels' category opens in its own group. The plugin screens still show the category.
- The channel list of the TV player now shows a channel in every group it belongs to. A channel listed in several groups of the playlist was shown in the player only in the last of them.
- Sleep timer: the box is switched off on time. With a long timer the box was switched off noticeably later than the countdown ended.
- Sleep timer: a timer that was set again or cleared just when the previous one ended could no longer be cancelled and switched the box off.
- Sleep timer: when the box was not switched off at the end of the timer, the player showed a negative countdown.
- Sleep timer: the VOD player now follows the 'Enable Sleep Timer' setting and uses the selected power off action, countdown time and position.
- Glanz: the media library is now always loaded from the main ottg.tv server. With the sprintplay.ru server selected the media library did not open, because that server has no media library.
- TorrentTV: the category list of the media library can be switched in the popup menu between genres and types (films, serials, animation). In the type mode each category shows the number of its films, if possible.
- TorrentTV: the media library search now shows all found films page by page. Before, the search showed no more than 50 films.
- TorrentTV: a genre category of the media library and a filter by genre only now show all films of the genre. Some films of the genre were missing there.
- TorrentTV: the subscription info dialog has the 'Add money' button. It shows a QR code of the payment page: scan it with a phone to pay, no login is needed there. The code is valid only for a short time.
- TorrentTV: an error response of the server is no longer cached, so the media library is loaded again at the next attempt instead of failing for several hours.
- TorrentTV: a session rejected by the server is now renewed when the account info is requested. Before, the balance and tariff stayed empty until the session expired.
- XMLTV EPG: a failed check of a source with the ETag cache mode no longer deletes the downloaded EPG. Before, a network error or a server that rejects the check caused a full download and, if that failed too, the cached EPG was removed.
- XMLTV EPG: the day schedule of a channel is now collected from all parts of the EPG file. With sources written day by day a part of the day was missing.
- EPG cache: at plugin start the cached files of an XMLTV source that was not downloaded or indexed for 14 days and the JSON EPG cache files older than 14 days are deleted. The cache of removed sources no longer stays in the cache folder forever, a source that is still used is simply downloaded again.
- Auto detection of the channel ID column: a column with exactly one duplicate is no longer counted as having no duplicates, so two channels with the same ID are not merged.
- Requests to servers on a non-standard port now send the port in the Host header. Such servers could answer with an error or a wrong redirect.
- The extended settings have a new option 'Disable plugin update' (off by default, firmware r24 and newer).
- Fixed spelling and translation errors in the English, Russian, German and Chinese interface texts. The channel info of the English and Chinese interfaces showed the zoom value as the EPG shift.

### Version 9.1.1910
- Added TorrentTV provider support (https://ttvrun.one/)
- The provider configuration is now checked at plugin start: a provider whose API implementation file is missing is not shown in the list, and the VOD support is disabled when the VOD implementation file is missing
- The stream info of the EPG info window now shows the video codec (only the ffmpeg measurement knows it, the player does not report it)
- On the ATV boxes the technical info in the TV EPG window is toggled by the RED button instead of SELECT
- RU TV: the playlist server is now selected as a domain
- KLI Media: the playlist server is now selected as a domain (klimedia.su - Russia, klitv.pro - Europe)
- Kineskop Club is disabled: the provider is no longer shown in the list
- The edit categories screen can now protect a category (adult) and remove the protection. Removing the protection requires the adult password of the plugin, when it is set. Reloading the playlist keeps the protection.
- The edit channels screen can now protect a channel (adult) and remove the protection. Removing the protection requires the adult password of the plugin, when it is set.
- A channel can be played right from the edit channels screen: press PLAY or use the popup menu item 'Play channel (PLAY)'.
- The popup menu of the edit channels screen now has the 'Show channel url' item, which shows the live channel url in a dialog.
- The channel list of the TV player now shows the channel name you set yourself. A renamed channel was still shown there under its original playlist name.
- The channel icons source is now set by a button in the categories settings. The dialog lets you enable the Playlist, XMLTV and EPG server sources and set their order: the icon is taken from the first source in the list that has it. The previous source setting is converted automatically.
- The EPG server source takes the channel icon from the icon map of the ProIPTV EPG server, searched by the same channel id as the EPG.
- The plugin no longer asks the ProIPTV EPG server for the program of a channel the server knows only by an alias when the server has no program for it.
- When the EPG server icons source is enabled, the plugin warns when no EPG source is selected, or when none of the selected EPG sources belongs to the ProIPTV EPG server.
- The CLEAR button on the History group of the media library clears the whole VOD history (after confirmation).

### Version 9.0.1878
- Added Sharavoz.Pro support
- Optimized parsing and indexing of XMLTV sources
- Optimized M3U playlist parsing
- Optimized work with SQLite databases
- Channels that a source lists after the programmes are now found. Some sources split their channel list and put part of it in the middle of the file, and those channels were left without EPG and without an icon.
- Channels are also found when the channel id is not the first attribute of the tag. Such a source was indexed without any channels at all.
- XMLTV sources are now indexed by a bundled native indexer (bin/xmltv_indexer), which is faster and is the only way a source larger than 2Gb can be indexed at all. The plugin's own indexer is still used where the native one does not fit the device: firmware older than r22, or the limited apk version.
- XMLTV sources larger than 2Gb no longer stay completely without EPG. Such a source is now indexed in full, and the EPG of channels placed past the 2Gb mark is read as well. When the native indexer cannot be used, the source is indexed up to the 2Gb the player itself can address and the reason is reported.
- The channel and icon index is no longer rebuilt at every plugin start when it is already up to date
- The EPG on the open screen now updates as soon as background indexing of an XMLTV source finishes on every device, including Android TV boxes running the Dune HD app. Before, those boxes found out only by checking every second, and the TV player screen missed the event when the sleep timer was off.
- Significantly optimized EPFS file generation for NewUI. The file is now written row by row, so memory use no longer grows with the size of the playlist, and generation on large playlists is noticeably faster. Toggling the favorites move mode no longer rebuilds the whole screen.
- NewUI now shows the channel name you set yourself. A renamed channel was still shown there under its original playlist name.
- Fixed the missing icon of removed channels in the NewUI "Changed channels" row
- Fixed the screen layout in NewUI when the "Continue watching" row is shown
- Channel search in NewUI: "Search" item in the popup menu of the channel and of the left side menu. Found channels open in a separate screen, a new search from there replaces it.
- Search results in NewUI are split into rows by the groups where the channels are found, a channel that is in several groups is shown in each of them. A single row of all found channels can be set in the NewUI settings ("Split search results by groups").
- The EPG shift set in the program dialog was applied, but the dialog was not redrawn with the new shift
- Fixed the list of qualities for series in the Edem and Mirkino media libraries: it showed the data of the last episode instead of the first
- Speeded up the channel, category and media library lists, and the check of playlist matches against XMLTV and Internet EPG sources
- Cleaning up program descriptions now also removes advertising and contact lines: links, phone numbers, social network and messenger addresses, advertising marks
- The rules for parsing and cleaning up program descriptions are now updated from the server without installing a new plugin version. If the server is not reachable, the rules from the installed plugin are used.
- The file name is checked before restoring settings from a backup. An incorrect file now produces a clear error.
- Improved error handling of file operations during backup, restore and EPG indexing
- Fixed errors in network requests (curl): response caching, cache clearing and error handling
- Fixed errors in regular expressions, speeded up the translation lookup
- The log verbosity level is now applied immediately at plugin startup
- The VOD media info dialog now shows the real bitrate of each stream, the same measurement is used by the stream info of the EPG info window. The stream is sampled for a few seconds, the sampling time is set in the extended settings (3-30 sec, 5 sec by default).
- Fixed a crash of the bundled ffmpeg on streams with video, which left the media info dialog without a bitrate
- The User-Agent set in the playlist with #EXTVLCOPT:http-user-agent is no longer overridden by the channel's dune_params
- The list of ProIPTV EPG sources is now loaded from the EPG server (epg_presets.json created by proiptv-epg-converter). If the server is not reachable, ProIPTV sources are not shown.
- Your own EPG server created by proiptv-epg-converter can be added in the Internet EPG sources list (popup menu - "Add ProIPTV EPG server"). Enter the server address, and its sources appear in the list for selection.
- Media info for VOD moved to a separate popup menu item, so the VOD info dialog now opens instantly
- Mir Kino: all qualities of a movie can be played. Only the main version played before, the other qualities did not start.
- Mir Kino: the original file is played as is, without conversion on the server. The audio track is selected in the player, all tracks of the file are available.
- Mir Kino: the saved authorization is checked correctly, so the plugin no longer logs in again on every start. If the authorization expires during work, the plugin logs in again automatically.
- Mir Kino: series open faster, the episodes list is loaded with one request per season
- XMLTV and Internet EPG Server caches are now kept in separate folders (xmltv_epg_cache and json_epg_cache by default), each set in the plugin folders settings.
- EPG info window on the INFO key during TV playback, enabled by default and switched off in the new "EPG view settings" window ("EPG window on INFO key"), where the EPG and category/channel font settings moved from the interface settings. It shows the program with its picture, and the genre, ratings, year, country and the people involved, each on its own line. The stream info is taken from the player (resolution, audio codec, language, bitrate), and a bar shows the playback position. LEFT/RIGHT browse the programs of the channel, ENTER plays the shown program from the archive, PLAY returns to the program on air, SELECT shows the technical info of the stream (resolution, bitrate, audio tracks).
- The stream info of the EPG info window can be measured by ffmpeg instead of being taken from the player ("Stream info in EPG window" in the EPG view settings, "Player" by default). The live or archive stream is sampled in the background for the media info sampling time, and the resolution, audio codec, language, bitrate and audio tracks are replaced as soon as the result is ready. The result is kept for 5 minutes for the same stream. The check opens one more connection to the stream, so a provider that allows a single connection can interrupt the playback. Not available on Android TV boxes running the Dune HD app, there the info is always taken from the player.
- The "Media info" item is removed from the channel popup menu, the stream info is shown in the EPG info window. The media info of VOD stays in the popup menu of the series.
- The provider VOD playlist can be switched right in the media library: the popup menu lists all VOD playlists of the provider.
- The XMLTV sources list shows the stage of a source being processed: "Downloading..." with the size downloaded so far, then "Unpacking..." and "Indexing..."

### Version 8.2.1800
- Improved EPG search for Internet sources
- XMLTV sources from the playlist are automatically selected when first added
- Selected XMLTV sources were not always checked and indexed when the plugin was launched

### Version 8.2.1792
- Redesigned work with internet EPG sources.
- Added the ability to use internet EPG sources not only with templates, but also with regular playlists. However, this will depend on the playlist being compiled correctly.
- The EPG settings for internet sources have been redesigned. It now resembles the XMLTV settings screen. You can select the sources to use and their priority.
- Added the ability to check playlist and XMLTV matches for EPG content for playlist channels.
- The same option is available for internet sources on my EPG server (proiptv).
- Added a combined EPG mode: internet sources + XMLTV. The EPG search is performed first in the internet source, then in XMLTV. On my EPG server, the source data is the original XMLTV, so adding it "just in case" makes no sense.
- When viewing the EPG from the channel list (NOT IN THE BROWSER!), it shows where the EPG was found. - Added parsing of TV program descriptions in the EPG for display in ExtEPG.
- As always, don't forget about backups!

### Version 8.1.1752
- The use of drm-play sources has been completely removed from the plugin
- Added Internet sources for providers that were not in drm-play. Now all templates have their own Internet EPG source
- The plugin uses the new features of my xmltv -> json converter on the EPG server.
- Added advanced EPG search for Internet source, the same as implemented for XMLTV. If the EPG ID specified in the playlist is not found, a search will be performed by the channel name. This partially corrects the shortcomings of the playlist compilers.
- Optimized requests to my EPG Internet server. The plugin checks whether the specified EPG IDs are on the server at all, and if they are not, then a request to the server is not made. This reduces unnecessary load on the server.
- The new converter also provides additional information extracted from XMLTV, so it is now possible to use Ext EPG (extended EPG) for Internet sources. But it all depends on the source XMLTV
- Improved caching for EPG to reduce server load.

### Version 8.0.1744
- Due to drm-play issues, added own EPG server for a limited number of XMLTV sources
- Added EPG Internet source for iptvx.one
- Information about channel stream info is placed in a separate dialog
- Playlist list sorting did not work
- Completely disabled plugin launch when auto resume is disabled.
- Fixed a bug with updating selected Internet EPG sources

### Version 8.0.1736
- Added check for Favorite channels if the channel has been deleted or its ID has changed

### Version 8.0.1734
- Slightly tweaked the font size in the channel browser for categories/channels
- Added category icon reset to the context menu
- Fixed a bug with the processing of shared Favorites
- Added "help" for editing channels/categories
- The Yosso media library has been switched to standard M3U. Not the best option - but at least something
- Added support for the tvg-description attribute for the Yosso media library. But Yosso removed this attribute to please the crooked developers of Android players
- Fixed context menu for m3u VOD playlist playlist
- If the link in the provider's playlist does not match the template common template, the channel ID is automatically switched to the link hash. (Hello "borrowed" Wink channels links of the Yosso regional playlists)
- When resetting the User-Agent, the changes took effect only after the plugin was reloaded
- Fixed a plugin crash when adding a new Sharaclub template
- Fixed a bug when creating an Internet source list, which led to the inability to use the Internet source for a new IPTV provider template.
- Fix translation

### Version 8.0.1718
- Fixed a bug with selecting the start screen if the playlist list is selected as first
- Playlist selection has been removed from the context menu of the category screen if the playlist list is selected as the start list
- Setting the screen view of the playlist list is now saved in the plugin settings instead of the playlist settings.
- Fixed a bug with showing donate QR codes
- The CLEAR button in the list of XMLTV sources now simply clears the cache. And does not delete the source. Delete only through the menu. For safety.
- Fixed a database query error for showing favorite channels.
- Added a setting to completely disable VOD support for the selected IPTV provider.
- Removed VOD support for Yosso (they can't make it).

### Version 8.0.1706
- For the latest r24 firmware, the ability to lazy load icons from XMLTV is available. The plugin starts faster, icons are shown after the XMLTV processing is finished
- Reduced memory consumption when parsing an M3U playlist
- Added ready-made links for popular XMLTV sources
- Added setting of the maximum available memory for the plugin (for large playlists)
- Added setting to enable/disable the display of the number of channels/hidden in the category information (also slightly speeds up the loading of the plugin for large playlists). Disabled by default
- Changed the assignment of colored buttons on category/channel screens
- Added editing screens for category/channel lists. Moving, renaming, icon assignment actions moved to them
- Added the ability to move a group of categories/channels. Selection by pressing the Enter/Ok button. Clear all selected - CLEAR. 3 modes of moving categories/channels by LEFT/RIGHT buttons - step by step, page, begin/end
- Added the ability to rename a category/channel
- Added the ability to view current links to the playlist/VOD for provider templates (press Info button on the playlist)
- Added the ability to launch the plugin from the playlist list screen, not the channel categories of the current playlist
- Added the ability to select the last used folder when changing category icons/wallpaper
- Some settings have been moved from the Dune memory to the plugin database and will now be restored from the backup
- Fixed a bug where the plugin forgot the order of the EPG Internet sources when exiting
- An additional playlist of the VOD has been added for the RU TV provider
- Updated Sharavoz/Uspeh/TV Team configurations
- Added missing menu items for NewUI
- Updated translation

### Version 7.1.1660
- Updated Sharaclub API
- Added support for filter by year for Cbilling/Antifriz
- Minor fixes to the location of elements in the EPG display dialog
- Updated playlist links for CBilling
- Changed the mechanism for selecting audio streams in VOD (via the context menu) for providers who support it
- Added the ability to select an audio stream for Mir Kino
- Episode/movie selection screen shows information about the available quality and audio stream options for it
- Fixed a bug loading the list of movies in VOD for IPTV Online
- Fixed a bug with sorting Internet EPG sources
- Fixed a bug with passing a link for an external player
- Fixes and additions to the channel information/VOD dialog
- Remaining problems. For Mir Kino provider, the server does not always returns a 1080p video stream if it is selected by default (perhaps no one has requested it before you). Alternatively, switch to 2060p and start playing, or for non-ATV devices, request information about the movie by pressing the Info button. After that, switch back to 1080p and everything will continue to work as expected. The problem is definitely on the server side and their admins have been informed of this. Until they fix it, dance with a tambourine. ;)

### Version 7.1.1640
- Added support for VOD provider Mir Kino (https://mir-kino.pp.ru/) (Former BCU Media VOD)
- Added external ffmpeg to correctly determine information about streams. Therefore, the plugin has become "fatter". The system ffmpeg has problem with https links. As soon as they add a new version to the firmware, I will remove it. 
- Added the ability to view stream information for VOD
- Improved display of channel/VOD information in the window
- The caching range of the Internet EPG source has been expanded to 7 days. For example, drm-play gives all the information for several days, i.e. all from original XMLTV. Therefore, you can check and pull the server less often. 
- Added a new playlist server for Yosso
- Changed playlist link for IPStream provider
- Removed Internet EPG sources for Uspeh and IPTV Online (drm-play no longer supports them)
- Updated configuration for ITV Live
- Increased the timeout for sending the log to the developer (my current server is a little slow)
- Removed extension detection for Sharavoz VOD stream (Server is configured incorrectly and external players are going crazy)

- ### Version 7.1.1620
- Fixed a plugin crash when calling from the system settings section
- Added support for multiple VOD playlists (for the future)
- The setting for selecting Internet sources has been moved to the plugin settings database (now saved in the backup)
- More information about the VOD type (Server/M3U)
- Updated translation
- Removed logos of providers no longer supported by the plugin
- Configuration: New domains for Glanz
- Configuration: Added EU/RU playlist mirrors for Uspeh (changed from switching server)
- Configuration: Added Allway TV provider (https://allway.tv/) - a non-standard clone of Edem, but without a VPortal
- Configuration: Added IPTV Cinema provider (https://iptvcinema.ru/)

### Version 7.1.1596
- The plugin interface settings window was not shown
- Additional check for the path to the icon pointing to a local file

### Version 7.1.1594
- Added translation to Chinese Simplified
- Redesigned playlist settings window
- Fixed incorrect display of colored buttons when selecting a file/folder in Folder Screen
- Added the ability to disable NewUI support
- Added the ability to change Internet sources
- Added processing of folder selection containing []{} characters
- Added the ability to select a broadcast server for Vivamax
- Added the ability to select a playlist domain for SatQ
- Added country filter for Sharaclub/IpStream/Glanz
- Clarifications for the IpStream/iShara media library
- Added the ability to select the BCU VOD media library as a separate provider
- Added the ability to change the priority/disabling of Internet EPG sources if there are more than 1 of them. In the playlist settings.

### Version 7.1.1576
- Download management plugin settings moved to a separate settings screen
- The query cache is forcibly cleared when the plugin is updated
- Added a button to clear the query cache
- Added checking of some plugin parameters for correctness

- ### Version 7.1.1574
- Added another option 'XMLTV + Playlist' to select the channel icon
- Some provider settings are disabled if a direct link to a playlist or file is selected
- Fixed errors in obtaining account information in CBilling, TVTeam, TVClub
- Fixed a bug with selecting a channel icon from an XMLTV source
- Fixed an incorrect error message when importing a file with links

### Version 7.1.1564
- The link for movies in the CBilling VOD was formed incorrectly

### Version 7.1.1562
- Added the ability to view the current EPG (the one called up by the SUBTITLE button) to the plugin information dialog.
- Resuming playback when launching the plugin is forced to stop if the playlist was previously changed.
- Added a workaround for links to icons in the 1ott provider playlist (guys from 1ott, you really need to specify the protocol!)
- Added a new server request cache. Mainly applicable to VOD. Added due to the specifics of the JellyFin API.
- Added an additional API Domain setting (for some providers, this is critical because the command processing server and the playlist download server are different, for example, TV Team and its clones).
- Added the Yosso VOD. Implemented JellyFin API support.
- Added an addition to XMLTV processing. Those who write XMLTV generators have hit the bottom. Well, maybe we should start reading the docs for example?
- Additional checks for successful XMLTV unpacking
- Fixed display of the Changed Channels category in NewUI (old and outdated settings could affect this, causing the plugin to not display this category)
- Fixed processing of additional data for Ext_Epg. If information supported by Ext_Epg is available in the XMLTV or Internet EPG source, it is passed to the Ext_Epg plugin.
- Fixed an error indexing XMLTV sources when multiple are selected.
- Fixed an error updating NewUI after rebooting the Dune HD box.
- Fixed a clean install bug
- Fixed some errors when selecting a folder/file.
- Fixed errors when updating/clearing the XMLTV/Internet source cache.
- The "Add to Favorites" function, where used, now binded to a FAV1 button (new remote controls).
- The "Delete" function, where used, also binded to a CLEAR button (if you have one, please use it).
- Updated configuration for Shura TV, TVTeam, and Sharaclub.
- Reworked ETAG (If-None-Match header) processing for more consistent information retrieval and to prevent erroneous deletion of the existing EPG cache in the event of server connection issues. If we couldn't test it, we're not changing anything.
- The color button bindings on some plugin screens have been revised.
- The plugin now automatically checks the relevance of all selected XMLTV sources if the corresponding XMLTV engine is selected.
- The plugin title (indicating the current playlist) is now displayed consistently in both the top menu and the popup.
- The ability to select a set of Internet EPG sources has been removed. Now the plugin simply tries to find EPG in all available sources specified in the provider's configuration. This takes a bit longer, but is more reliable. It also helps resolve issues with multiple EPG sources in a playlist, such as TV Boom.
- The channel loading algorithm has been improved; the plugin now requests/updates the playlist less frequently after executing certain commands.
- Improved XMLTV indexing error handling. In the event of errors, the plugin attempts to display an error message (unfortunately, displaying an error message is sometimes impossible due to limitations of the Dune API).
- Reduced the number of requests to the API server for information about subscriptions, servers, domains, etc.

### Version 7.0.1478
- Added setting to disable the Sleep timer
- Added a setting for the timer Sleep method. As in the system or disabling the video output
- The ability to change the broadcast server for TV Team has been returned
- The display of the current playlist in the top menu has been returned. I had to try very hard
- Reworked the handling of buttons in the preview browser. All colored buttons in this mode work as specified by the Dune engine
- Reworked the auto resume handling to work correctly in NewUI and Classic
- Fixed handling of some errors in NewUI
- Fixed translation strings for some NewUI context menu items

### Version 7.0.1460
- Prevent the plugin from running if the set-top box tries to resume viewing, but auto resume disabled in the plugin settings
- The Sleep timer did not work on some devices

### Version 7.0.1452
- Added the ability to use multiple images of the TV show from xmltv (if exists) in the Ext EPG
- Adjust the start of the day depending on the time zone (DuneHD recommendations)
- Added font size change setting for groups/channels in the window in the Play mode
- Added a warning when selecting the XMLTV engine about the absence of selected sources
- Resume play is now available for VOD as well. That is, instead of the TV channel, the movie will resume if it was turned off while watching
- Added a Sleep timer when watching a show or movie. NOT available for ATV devices (based on Homatics)!
- A yellow button in the Play mode calls a window with a fixed selection of the sleep time.
- Green button in the Play mode - manual sleep timer mode. The step can be changed in the plugin settings, the default is 1 minute.
- Red button in the Play mode - disabling the timer. You can also disable it by selecting "No" as the sleep timer dialog called by yellow button.
- 2 minutes before sleep, OSD with a countdown is shown, the countdown start time can also be set in the plugin settings
- When you exit from Play mode of TV/movie, the sleep timer turns off!
- A new mechanism for notifying the plugin when XMLTV indexing is complete, now the plugin does not check the state of the process every second and does not waste resources on it. NOT available for ATV devices (based on Homatics)!
- Fixed a spelling error in the Sharaclub subscription window
- Fixed an incorrect plugin error message on the EPG setup page
- Fixed a bug with calling the internal timer in NewUI
- Fixed a bug that did not allow you to select a link or a provider playlist file
- Configuration: added the ability to change the domain for the API for providers IPTVOnline/Tvizi (for previous versions of 7.x, you may need to go to the provider settings and select the desired domain)
- Configuration: VivaMax provider added
- Configuration: Updated configuration for Peak TV

### Version 7.0.1422
- Fixed a bug that caused the plugin to crash if an error message was displayed
- Fixed a bug that caused the plugin to crash when calling the settings password dialog
- Removed support for caching playlists at the web server level. Link shorteners have problems with it

### Version 7.0.1416
- Changed the organization of settings. Now they are all grouped by the settings of the plugin itself and separately the playlist. Access to the settings is also available from the context menu on the plugin icon
- Added the ability to use links or a file from the account for provider templates (Playlist Settings -> Provider Settings). The correctness of the playlist format is not checked. Since many providers have a "zoo" of playlists of varying degrees of information. As a rule, the most suitable is m3u8 for Ott Navigator
- For provider templates, it is now possible to have a common "Favorites" for all provider playlists. When changing the settings, the option to copy favorites to/from the general from/to the current one is requested
- Personalized caching settings for each playlist of the provider template
- Returned the ability to add a playlist that is located on a network drive for all consoles except "certified"
- Added the ability to "Do not check cache" of the playlist. That is, it can only be updated forcibly from the "Update playlist" context menu
- Added caching setting for VOD m3u playlists
- Slightly changed the mechanism of the "Watch History", now the plugin will not try to update the EPG for all channels in the history at startup (when updating NewUI files).
- In NewUI, channels in the "Watch History" are signed with the date and time when watching the program ended (if there is an archive)
- Hidden channels that have been added to "Favorites" before are marked with a special icon.
- Made a global channel search by name, not just in one specific category
- The last value of the search is now remembered
- Added clearing of VOD "Playlist" from movies that have disappeared from the media library
- Added display of information about the availability of a VOD for a playlist or when adding a new provider template
- Changed some translation strings
- Fixed a bug that caused the playlist cache to be cleared when quickly switching by hot buttons
- Configuration: Updated template settings for TVIZI, TV Team, SatQ, Skaz, 1USD, FoxTV
- Configuration: Added online EPG sources for RU. TV and Uspeh
- Configuration: Removed HNMedia provider, now KLI Media
- Configuration: Removed unsupported XMLTV sources from tv.team

### Version 6.2.1358
- Fixed a bug with caching links to regular playlists

### Version 6.2.1356
- Clicking the 'Play' button starts processing the XMLTV source in the XLMLV source list
- Added connection and download timeout settings in the advanced plugin settings
- Cache of Internet sources moved to the plugin folder from a temporary folder so that they do not disappear after the plugin is reloaded
- Playlist cache moved to the plugin folder from a temporary folder so that they don't disappear after the plugin is reloaded
- Information about hidden channels on the category screen is updated after changes
- Added an additional script to hide channels 'Hide SD channels if HD is present'
- Reworked the download mechanism to improve error handling. Now timeout errors do not lead to incorrect processing of partially downloaded playlist
- Fixed a bug with incorrect clearing of the EPG cache for XMLTV and Internet sources
- Updated API for IPTV Online provider. To solve blocking problems
- Improved the window for displaying channel information
- Due to frequent problems with downloading a playlist template from epg.one (for Edem and his clones), a playlist mirror selection setting has been added. Look into provider settings

### Version 6.2.1334
- Added the ability to configure the playlist caching time. From 1 hour to 7 days. Look into Playlist settings
- Added the ability to configure the caching time of the Internet EPG source (for provider templates). From 1 to 12 hours. Look into EPG Settings
- Configuration: Added additional domains for Sharavoz
- Configuration: Removed EPG source from Sharavoz. It looks like dead. Only epg.drm-play remains
- Fixed a bug with showing the name of the program in NewUI
- Fixed a bug that could not restore hidden categories

### Version 6.2.1320
- Added the ability to export playlists and external XMLTV sources to a text file for quick import later
- Returned the ability to clear the browsing history with the 'clear' key or through the popup menu from the category screen
- Expanded the ability to adjust the EPG shift for each channel individually with an accuracy of 5 minutes and a range of +/- 23 hours
- The dialog for showing the current EPG on the channel screen is supplemented with an indication of the elapsed time since the start of the program
- Fixed a crash when calling up advanced channel settings

### Version 6.2.1310
- Added the ability to configure the EPG shift for each channel individually
- External player playback, zoom and EPG shift settings are placed in a separate dialog
- The media library shows additional information and a poster for the season (if any)
- Added a 'fix' for playlist "compilers" who don't know that the playlist should have a tag #EXTM3U
- Display an error message when manually starting XMLTV processing
- When adding an IPTV provider, additional information (ID and type of access parameters) is shown according to the template. This information is useful when adding through a playlist list
- Configuration: Added Skaz TV provider (http://skaz.tv/)
- Configuration: Added additional domains for Sharavoz
- Configuration: Changed KLI Media settings
- Configuration: Changed playlist link for RusskoeTV
- Configuration: Changed Internet source for PeakTV
- Configuration: Added the ability to change the stream type (HLS/MPEG-TS) for ReflexTV
- Fixed a bug that did not allow you to change the Internet EPG source if it was removed from the configuration

### Version 6.2.1294
- Minor changes in working with the database
- Fixed a bug adding a link to a playlist

### Version 6.2.1290
- Due to some changes, drm-play has updated the algorithm for generating links to requests to the EPG server
- Added a current link to the EPG Internet source to the channel information

### Version 6.2.1280
- Converting html tags into XMLTV, which are sometimes found in the text
- Additional view of icons in VOD (5x3)
- The 'Select or Edit Playlists' item in the context menu has been moved to the top of the list.
- Correct indication of the name of the playlist (if different from the name of the provider)
- In the message about sending the log, the model of device is indicated. For information to the user
- Fixed a bug with getting some attributes in the M3U parser
- Fixed a bug with launching the plugin from a separate VOD icon
- Configuration: BlinkTV replaced by ReflexTV (renamed)
- Configuration: 2tv Provider Support (https://2tv.biz/)
- Configuration: Additional Internet EPG source for Sharavoz
- Configuration: Additional domain for Sharavoz

### Version 6.2.1264
- Time zone is taken from Android settings, old PHP code "compatible" with Sigma set-top boxes removed
- Added program time information when calling the current EPG for a channel in Classic
- When patching/restoring the palette, a full reboot of the console is no longer needed. Dune Shell reboot only.
- Fixed a bug that did not allow you to select a file with a list of playlist links

### Version 6.2.1260
- Added ability to create internal playlists for M3U-based VOD (e.g. for watching TV shows)
- Backup/Restore moved to the plugin context menu, removed from the settings
- The History setting has been moved to a separate settings screen
- Added an additional setting to fix the text color palette (Air and Silver skins or skins based on these skins mess up the default palette for unused colors).

### Version 6.1.1240
- NewUI: TV program time was calculated incorrectly for the current time zone

### Version 6.1.1238
- Fixed incorrect line ending (CRLF instead of LF) in scripts for ext_epg
- Configuration: Additional settings for Cbilling/Antifriz have been reverted back

### Version 6.1.1234
- Due to problems on the provider side has disabled additional settings for Cbilling/Antifriz
- Fixed a bug with showing categories for M3U-based VODs

### Версия 6.1.1230
- Clarifications for calculating the time zone for NewUI (for Classic, it is calculated differently)
- The sorting order of categories in the OSD player did not coincide with the real sorting of categories.

### Version 6.1.1226
- NewUI: Added the ability to disable the continuous channel flow mode. In this case, NewUI slows down a little less
- NewUI: Optimizing data generation for NewUI. Now it's a little faster
- NewUI: For adult channels, the preview does not ask for a password, but simply does not show the picture. Unless the password is disabled.
- NewUI: After clearing History/Favorites/Changed channels, the screen did not update
- Fixed a bug if the channel ID detection was selected in the playlist properties
- Handling situations when there was a comma in the channel name in the m3u file, which is forbidden by the standard, but who care?
- Added DST handling to correctly display XMLTV download time (hi there to the ancient PHP used by Dune API)
- Optimize SQL queries for faster synchronization of playlist changes. Now on VERY large playlists, the plugin does not fall with the operation time exceeding
- The data in the information on the playlist screen did not update after editing it
- Secure file generation for ext_epg, sometimes ext_epg blocked data from being written by the plugin

### Version 6.1.1216
- Correct time zone and daylight conversions for ext_epg

### Version 6.1.1214
- Another update to XMLTV indexing for "too smart" contributors
- Added the ability to copy an XMLTV source from a playlist to the list of external sources
- If the XMLTV source is present in the playlist and it is shown as a separate icon in the external list
- NewUI: added the ability to show the number of channels in the category name
- Configuration: New domain for Glanz
- Configuration: Support for IPTV provider Shurik TV (https://schuriktv.nethouse.ru/)
- Added display of subscription information for Shurik TV
- Category icons are updated if they have changed in the playlist and are not manually set by the user

### Версия 6.1.1202
- The API method of determining a full-size remote control for Google like devices did not work. Added an item in the advanced settings to enable the capabilities of the full-size remote control

### Version 6.1.1200
- Toggle shortcuts are available for premier/homatics/boxy boxes with a full-size remote
- Slightly reworked XMLTV handling to reduce the number of locks during indexing
- Reduced the frequency of data search queries in an XMLTV file to get an EPG channel
- Allowed editing caching parameters for XMLTV sources specified in the configuration
- Sources with incorrect parameters (error updating old settings) are deleted automatically
- If the playlist file does not exist (it is a file, not a link), then it is marked in the playlist list
- Improved batch processing of adding playlists
- The old password for adult channels or settings protection is no longer asked if it has been disabled
- Deleting a playlist or XMLTV source is bound to the CLEAR button
- Added display of all information about the XMLTV source by the INFO button or through the popup menu, some of the information has been removed from the right column in this dialog
- Implemented return to the list of categories when calling the list of playlists on the plugin icon and selecting a new playlist
- When starting VOD from Watch History, the movie info window is no longer shown. Go directly to the list of episodes or episodes
- Optimized some playlist database queries for faster execution
- Updated translation for strings that have not been translated (Channel Information)
- Fixed VOD playback from the last viewed position
- Returned correct handling of the Play key on the plugin when Autoplay is disabled
- Clarifications to determine the Channel ID. Empty values were not taken into account when counting duplicates and, as a result, choosing the wrong method
- Fixed some error messages when downloading a playlist
- Fixed some bugs updating old settings dune_params
- Can't change playlist name
- New channels from the playlist were simply added and not listed in the Modified category
- Channel name, category and adult status are updated if they change in the playlist
- Incorrectly reset sorts and channel numbering
- Information for extended EPG (ext_epg) could not be written correctly if the channel name with Cyrillic or other non-Latin letters was used as the channel ID.

### Version 6.0.1154
- Playlist shortcuts work on the Channels/Favorites/History and NewUI screen
- Fixed a bug with replacing the selected XMLTV source when adding a new link
- Fixed a bug with processing serials for VOD
- The Use dune_params setting was not disabled
- In some cases, XMLTV was processed twice when the plugin was loaded
- Sometimes the EPG cache was not cleared correctly

### Version 6.0.1146
- Fixed another bug when adding the Edem provider
- Auto start and Auto play settings did not work
- Non-standard Favorites icon was not shown in the OSD player
- Channel icons in the OSD player were taken only from the playlist
- When restoring a backup, the settings folder was not cleared
- Fixed a bug when displaying channel information if the M3U playlist did not contain an infomation header
- Unnecessary error message when uninstalling a plugin
- Fixed a bug with adding/editing XMLTV sources
- UserAgent configuration was not remembered
- NewUI: The channel number has always been 0. The channel number now matches the order in the playlist

### Version 6.0.1130
- Fixed a bug with adding the Edem provider
- Fixed a bug with channel search
- Fixed a bug with changing the settings for displaying special categories (Favorites/Watch history)
- Fixed a bug adding a link to a playlist
- Fixed a bug with updating the plugin background when changing the playlist
- Setting up EPG emulation was not enabled
- The history folder was not created during a clean plugin installation
- Minor fixes in the M3U parser
- Added a check for Extended EPG support for the current Dune HD firmware
- Favorites/Browsing history/Changed always used playlist icons, regardless of icon source settings
- XMLTV sources from the plugin configuration were not saved in the general list
- Clearing Favorites and Browsing History has been removed from the context menu of the category screen

### Version 6.0.1110
- Support for set-top boxes with revisions less than r21 has been discontinued and this update is not available for them (Sigma r11 and new set-top boxes with r19 and r20 firmware). For new devices, I recommend updating the firmware to the current r22 or r21
- Completely redesigned internal storage engine to reduce processing time and memory consumption. Everything is transferred to the sqlite database engine. Non-sqlite devices are not supported (mainly on Sigma processors)
- All settings will be converted to the new format. When updating plugins versions earlier than 6.0, it is suggested to make a backup copy of the settings
- Added support for Extended EPG, enable/disable settings in the Playback Settings setup screen
- Added editing playlist parameters from Playlist screen
- Added editing of link parameters from the XMLTV list screen
- Expanded the list of supported XMLTV tags for use in Extended EPG
- Redesigned popup menu on the category screen.
- Icon selection options for a playlist have been moved to playlist settings
- Added a point to select the best option for the Channel ID
- Added setting to hide categories for adults
- Added the ability to assign a shortcut to switch to a playlist (only for full-size remotes, keys 0-9)
- Settings dune_params, UserAgent, etc. moved to a separate playlist settings screen
- Playlist name is no longer shown in the header (the name of the current playlist can be viewed in the context menu)
- Removed https -> http conversion as irrelevant for new devices
- NewUI: Fixed icon for channels without icons if square icons aspect ratio mode is selected

### Version 5.1.1014
- Added confirmations when clearing Favorites/History/Changed channels
- Fixed bug getting ETag for xmltv cache in case of redirect to another link
- Fixed a bug with removing a deleted channel from Favorites
- Fixed a bug with moving the playlist to the end/beginning of the list
- Stalled XMLTV indexing flags were not always removed
- Fixed a bug with searching for icons in XMLTV sources if one of the sources was not indexed
- Added HN Media provider (via configuration)

### Version 5.1.1000
- Added display EPG on the SUB button or via the context menu in the channel list
- Faster processing of deletion TV history
- Minor improvements in channel ID detection when adding a playlist
- NewUI: Slight optimization of EPFS generation

### Версия 5.1.988
- Updated XMLTV processing engine to fix new bugs of EPG providers (Yosso).
- XMLTV processing on Android devices is speed-up by 1.5-2 times
- Information about the XMLTV source is specified more accurately.

### Version 5.1.984
- NewUI: Added channel preview for the History category
- NewUI: Minor changes in the context menu (Playlist refres moved to the first menu item)
- NewUI: Removed EPG fan art processing error if it is not present in the EPG source
- Minor version checks
- Update translation

- ### Version 5.1.976
- Added Velestore provider (via configuration)
- If no XMLTV EPG source is selected, the corresponding message will be shown instead of the TV program
- Fixed a bug where it was impossible to select the detection of the channel ID, the source of channel icons, the type of archive
- A slight clarification of the M3U parser to determine the channel name

### Version 5.1.966
- Added additional channel/favorites views (for square icons), thanks to igores
- Settings for views categories/channels/etc. are remembered for each playlist
- Fixed a bug with parsing M3U playlists in the VOD
- Updated icon library by Viktor (thanks to igores)

### Version 5.1.962
- Faster response times for manual channel/category sorting
- Updated Filmax, RU TV configurations
- Provider Uspeh support has been returned (only for playlists from the Telegram bot!)

### Version 5.1.954
- Default setting: Show VOD category was not saved correctly
- Soeed up exit from the plugin.

### Version 5.1.952
- Default settings were not applied when creating a new playlist

- ### Version 5.1.950
- Added checking and setting default settings for plugin configuration
  and the received settings of the provider's account in case of changes in important parameters and updates of old settings.

### Version 5.1.946
- Added a secondary internet source for TV Team provider
- By the default display of the VOD category could be turned off
- Additional provider parameters were not always saved

### Version 5.1.942
- Updated configurations for 101Film, BCU-Media, Sharavoz, Peak TV providers
- Removed support for the Uspeh provider. Until their admins straighten their arms.
- Added setting to disable the display of the VOD category
- Category display settings are now personal for the playlist, not global for the plugin
- Caching settings have been removed from the plugin settings and moved to the properties of xmltv sources.
  Now they are individual for each link. The setting is available through the pop-up menu in the list of XMLTV sources
- In the xmltv source information, information has been added to indicate whether this source supports automatic cache configuration.
  If not, then manually set the lifetime of the source xmltv cache, in order to avoid constant downloading and indexing
  every time you run the plugin.
- Removed the ability to add xmtlv sources as files. Now only the links and the list of links
- Fixed bugs related to the support of automatic caching of xmltv sources

### Version 5.1.924
- Fixed a bug that did not allow you to get into the additional settings of the provider
- Enabled VOD for PikTV

### Version 5.1.922
- NewUI: Added a mode to disable the display of the channel name
- NewUI: Settings are now playlist-specific instead of global for the plugin
- Fixed EPG configuration for TV Team

### Version 5.1.916
- NewUI: Added mode with 6 and 5 columns in a row
- All settings for NewUI have been moved to a separate item in the plugin settings
- Fixed caption for adding/removing to Favorites for the blue button in NewUI
- Fixed a request error for the EPG Internet source for TV Club

### Version 5.1.908
- Added the ability to select the type of playlist (link or file) for IPTV or VOD.
- Fixed a bug with adding/removing a channel to Favorites in NewUI

### Version 5.1.900
- Fixed selection of active XMLTV sources when changing playlist
- Minor fixes to the HTTP ETag caching mechanism
- If the EPG contains images of a TV program, they are shown in NewUI in the preview window
- Playlist/XMLTV source selection is now by the Enter button, and editing by the Blue button
- Fixed a small bug in Korona's VOD

### Version 5.1.890
- Fixed a plugin crash if there are no playlists in the list

### Version 5.1.886
- Added support for the Korona provider (https://korona-tv.top/)
- Added support for Pik TV (http://pa.piktv.top/)
- Added support for IPTV 360 (https://iptv360.ru/) provider, including for plugin versions 5.0.x
- Updated the configuration for Sharavoz (due to the blocking of some of their domains), including for the 5.0.x versions of the plugin
- Added an automatic algorithm for determining the Channel ID for links and M3U files based on playlist attributes. For existing playlists, you can change the algorithm only in the settings.
- Added the ability to move a category/channel to the beginning or end of the list. Toggle the navigation mode by pressing the SELECT button.
- Added the Hide Category/Channel action to the CLEAR button.
- Added additional XMLTV information on the source list editing screen.
- Added indication of the XMLTV download or indexing process on the source list editing screen.
- Added the ability to select an alternative Internet EPG source (not available for all providers)
- Removed the context menu for changing the playlist/xmltv source (if there are a large number of entries Dune UI glitch).
- Fixed the translation of some strings
- Fixed some minor bugs in NewUI

### Version 5.0.852
- Changes to the access parameters for the iEdem/iLook provider were not saved

### Version 5.0.850
- Fixed the media library filter when selecting the year for IPTV Online/Tvizi

### Версия 5.0.846
- Accelerated algorithm for searching icons in xmltv source
- Added checking and removal of hung xmltv indexing flags
- Updated translation

### Version 5.0.836
- Improved icon search mechanism in xmltv source. It is advisable to completely clear the weight of the EPG cache after the first run, because there have been changes in the database for storing information about icons.
- Removed erroneous clearing of the EPG cache when updating NewUI
- EPG for the channel was not updated during viewing after indexing ended

### Версия 5.0.832
- Fixed a bug with duplicating icons in the 'XMLTV' icon source mode

### Version 5.0.830
- Added a new mode to find channel icons 'Playlist + XMLTV'. If no channel icons are found in the playlist, the search will continue in the selected XMLTV sources
- Added UI setting for NewUI to change the location of the channel number on the preview screen
- An additional icon on the 'Edit XMLTV sources' screen indicating that the source is indexed
- Small fixes for NewUI (so that text does not overlaps the preview area)
- Fixed the order of the list of channels in a category for NewUI (the order set by the user was not taken into account)
- Fixed a bug with detecting the end of indexing process of an XMLTV source

### Version 5.0.820
- Fixed a bug for the "Use icons from XMLTV" setting, which breaks the loading of the channel list

### Version 5.0.816
- Added support for multiple XMLTV sources for a single playlist. Unfortunately, processing XMLTV is still a heavy task for older devices and low-end models, so it is not recommended to include all available sources. The order in which the EPG is searched is determined by the order of the sources in the list.
- Ability to manually start indexing the XMLTV source in the source list
- Added support for Blink TV (https://blinktv.cc/) provider
- API update for Sharaclub
- Fixed a bug with getting information about a movie in the IPTV Online VOD

### Version 4.2.802
- Added a new XMLTV cache management mode. Enabled by default. Most providers support the use of ETag. For those providers who can't properly configure their server or Cloudflare to use ETag, there is an option to switch to the old "manual" mode in the plugin settings.
- Changes in API IPTV Online

### Version 4.1.790
- Added support for the provider Nasharu TV (https://nasharu.tv/)
- Added support for Ott Pub provider (https://ott.pub/)
- Added support for the global catchup-days parameter
- Fixed a bug with displaying categories in Changed channels
- Updated preset settings for EPG web sources

### Version 4.1.784
- Additional functions for TV Team API
- Added additional XMLTV source for Yosso TV
- Fixed a bug with clearing indexes after updating the XMLTV source
- Fixed a minor bug with playlist loading
- Minor improvements for storing session/token files
- Updated translation

### Version 4.1.770
- Reducing the number of authorization requests for TV Team, so that the provider does not block when entering incorrect access data.
- More information is provided for playlist download or token request errors.
- Additional fields in the TV Team account information
- Changed the format of some requests in the plugin configuration
- Most requests to servers of IPTV providers for information/list of servers, etc., are now cached.
- Fixed a bug with checking the position database for XMLTV for Dune HD on Android.
- Tokens/session IDs are no longer saved in the settings, in order to avoid problems with transferring to another Dune HD
- Fixed a bug with setting the status of viewed/unviewed in the VOD

### Version 4.0.758
- Fixed a bug with duplicate provider when creating a new playlist

### Version 4.0.756
- API support for the TV Team provider. Subscription Information. Changing the server from the plugin. (access data has changed! Now this is the login and password to the user's account)
- Fixed a bug with duplicate provider after editing access data

### Version 4.0.746
- Fixed XMLTV indexing for Sigma devices

### Version 4.0.744
- Added support for Peak TV provider (https://peaktv.info)
- Optimize XMLTV indexing and storage
- Added the ability to select the source of icons when using the 'Internet EPG Server' engine
- Fixed a bug with resetting the default provider settings after editing access data
- Update translation

### Version 4.0.730
- VOD support for the provider TVIZI (access data for media library support has changed! now it is a login and password to the user account on the site)
- Editing of hidden channels has been moved to the popup menu of the channels list
- Plugin settings are now available via the popup menu on the categories and channels screen

### Version 4.0.722
- Fixed translation for some strings
- Added checking the correctness of playlist settings.
- Slightly redesigned the display of information about XMLTV channels/playlists/sources
- Editing XMLTV sources added to the plugin popup menu
- The blue button on the category screen now shows a list of changes
- The changelog is now downloaded up-to-date from GitHub. Without updating the plugin, you can view the list of current changes.

### Version 4.0.718
- Fixed translation for some strings
- Added an additional popup menu item to change the source of channel icons on the category screen (only if the XMLTV engine is selected)
- Changed the maximum number of menu items when changing the playlist (a large list was displayed incorrectly on Sigma devices)

### Version 4.0.704
- Provider settings are not initialized after a "warm" restart of the plugin

### Version 4.0.704
- Channel sorting menu is now available within a category
- Added the ability to add your own playlist (from the account) for the iEdem/iLook provider (through the popup menu - provider settings). Access data is used from the playlist!
- Added additional diagnostics to find the reason for resetting playlist settings (icons/sorting/favorites)

### Version 4.0.692
- Fix wrong rename category settings for some providers

### Version 4.0.688
- Changed the maximum number of elements in the popup menu for selecting XMLTV sources
- Category settings disappeared after switching from the provider’s playlist to a regular playlist

### Version 4.0.684
- If list of playlists is empty, then the window for adding playlists is shown, not the plugin settings
- Popup menu for adding an IPTV provider has been replaced with a new selection screen
- When adding an IPTV provider, you can see a link to its website or follow the QR code

### Version 4.0.678
- Added executable php-cgi for ARM (87xx) platform
- Correctly clearing VOD cache

### Version 4.0.674
- Added English version of the Changelog
- Update translation
- Minor fix for Glanz and SharaClub VOD

### Version 4.0.666
- Added support for the Uspeh TV provider (https://uspeh.tv)
- Minor optimization of downloading the VOD for Glanz (for older Dune HD)
- Fixed an error in defining an empty category in M3U

### Version 4.0.660
- The algorithm for determining channel ID for Yosso (as in IPTV Channel Editor) has been changed to correctly determine all channels. Unfortunately, your Favorites and Browsing History will/can be lost. Applause to Yosso admins.
- Removed support for changing servers for Yosso. Now, when changing servers, you will have to stomp your feet into the office.
- Additional message in case of parameter mismatch when sending the log to the developer.
- Fixed a bug in restoring hidden channels

### Version 4.0.652
- Added the ability to edit the list of playlists from the popup menu of the plugin
- Fixed bug with settings backup
- Fixed a plugin crash when selecting the quality menu in the Edem media library

### Version 4.0.642
- Added the ability to sort the list of playlists
- Setting the default playlist from the colored button has been moved to the popup menu
- Editing playlists and xmltv sources has been removed from the settings, only through the popup menu on the categories screen
- Fixed the operation of filters in the IPTV Online media library
- Minor changes in displaying information about the movie in media libraries

### Version 4.0.642
- Added handling of cases when playlist settings contained old or incorrect data
- Fixed error adding provider

### Version 4.0.636
- Added media library support for IPTV Online
- The access data used for IPTV Online is now different (login/password for the provider’s website) due to the support of the media library
- Added account information for IPTV Online
- Provider access settings and additional parameters are separated (access via popup menu on the category screen)
- Added support for additional provider playlists (if such a choice is available in the account or there are playlist options like in Edem). Now implemented for Glanz, IPTV Online, Edem
- Added support for changing icon proportions for iEdem/iLook in a playlist
- Optimized interface speed (reduced number of settings entries)
- Channel information in hidden categories is no longer saved to improve loading speed
- Downloading all information is now done via https proxy script (relevant for old Dune HD)
- In case of errors in downloading a playlist or media, more information is provided if possible

### Version 3.3.620
- Fixed error loading M3U media library

### Version 3.3.618
- Fixed a bug that prevented VPortal data from being erased
- Reworked https_proxy script for more flexible download settings
- Requests to download playlist and VOD data now always go through https proxy

### Version 3.3.614
- Added verification of correctness of VPortal data entry
- Disabled sending logs to developers from unsupported consoles
- Additional logging of playlist downloads. To analyze download errors
- Changes in provider configuration (does not require plugin update):
 Yosso server descriptions have been updated.
 The link for downloading playlists and EPGs for TV Team has been changed.
 Changed the channel ID definition format for Yosso
 Replaced links to Icon Pack from Xemu so that the author could change them himself

### Version 3.3.606
- Added a special case for determining the playlist archive type (hi to ITV Live admins)
- Fixed an error in selecting settings in the plugin for the playlist archive type. The archive type is selected by decreasing priority: specified for the stream in the playlist -> setting in the playlist plugin -> specified in the playlist or for the provider -> default (shift for HLS, flussonic for mpegts)

### Version 3.3.604
- Category display settings have been moved to a separate settings screen "Category display settings"
- Fixed error parsing M3U header
- Fixed bug with double / in paths

### Version 3.3.600
- Setting the display of the media library icon did not work correctly on older Dune HD models
- The number of items in each column of the 'Add IPTV provider' popup menu has been increased to 17 (older models do not support the column separator correctly)
- Fixed a small error when selecting the provider logo
- The buttons in the plugin settings have been slightly moved up (so that the last button does not go beyond the boundaries on Sigma Dune HD models)

### Version 3.3.596
- Forced disabling of the settings for displaying the media library icon when the option is disabled or there is no media library support

### Version 3.3.594
- The setting for displaying the media library icon has been inverted.

### Version 3.3.592
- In the interface settings, the ability to display the media library as a separate application has been added
- Minor bugs fixed

### Version 3.3.590
- XMLTV EPG source from the playlist is now shown in the edit list
- Added support for IPTV Best provider (https://ip-tv.best/) (via configuration)
- Servers for IPTV Online have been updated, now they are shared with Tvizi/IPTV Best (via configuration)
- When changing the XMLTV source, the cache of the selected source was mistakenly cleared
- When calling editing playlists/XMLTV EPG from the popup menu, it did not work correctly

### Version 3.3.578
- The 'Force Dune detect stream' setting was displayed incorrectly

### Version 3.3.578
- Added support for TopIPTV provider (https://topiptv.info/)
- Fixed php warning in the log if dune_params is not set
- The name of the icon library has been corrected to zedoar (at the request of the author)
- The icon library is downloaded and unpacked only if it is selected.
- XMLTV source was not updated when selecting the "Refresh" menu item
- The 'Force Dune detect stream' parameter has been moved to the playback settings

### Version 3.3.570
- The plugin requests additional confirmation to clear playlists/xmltv sources/restore changed groups/channels
- Added a crutch for providers who do not know that according to the standard there should be only one EXTM3U tag.
- Added menu items on the category screen for quick access to editing playlists/xmltv sources
- Fixed an error in reviewing SMB sources on the previous generation of Android consoles
- Added information in the cbilling/antifriz subscription to display the subscription to the media library

### Version 3.3.556
- Added 'Internet source' EPG for 101film provider
- Added 'Internet source' EPG for provider smile
- EPG settings not used when selecting 'Internet source' are no longer shown
- EPG caching time for 'Internet source' 1 hour (not configurable)
- Updated icon pack from Xemu
- Fixed a bug that sometimes caused the plugin to crash when changing the EPG engine
- Minor UI fixes for Dune HD Pro One 8K Plus (showing some menu items disabled for Homatics/Boxy)

### Version 3.3.546
- Added icon pack from zedoar
- Fixed an error in the prompt for adding new playlists/providers
- Fixed a bug that prevented sending the plugin log from Homatics/Boxy if the dune_plugin_logs folder is configured

### Version 3.3.540
- Fixed minor interface errors
- By default, JSON engine EPG is used for providers
- Updated link to the playlist of the provider russkoe.tv
- Fixed bug showing viewing history for VOD
- Improved EPG fuzzy search mechanism
- Links to the playlist for Edem have been changed from it999.ru to epg.one (old links will stop working on May 15)

### Version 3.3.530
- Added support for TV series for the Sharavoz library

### Version 3.3.528
- Added media library support for Sharavoz
- Menu for editing hidden categories is available on any category
- Fixed browsing history error for media libraries
- The category identifier in the Sharavoz media library was interpreted incorrectly

### Version 3.3.522
- Fixed exit from plugin settings if they were called from the shell
- Enabled forced stream detection for the internal player when selecting MPEG-TS in the provider
- Added a context menu for going to a channel in a category from Favorites/Browsing History/Changed Channels in the classic interface

### Version 3.3.508
- Disabled the ability to change the server for CRD TV
- Changed some translation strings
- Fixed script for displaying channel information for Pro One 8K Plus
- When loading a playlist, the default XMLTV source is taken only from the playlist. External ones must be set manually
- EPG settings. If an external XMLTV source is selected, pressing the green button on it again will disable it
- EPG settings. The list of external XMLTV sources shows the date of the last download

### Version 3.3.492
- Added mpeg extension (in addition to .ts and mpegts) when recognizing mpeg-ts streams using the link to add the ts:// prefix for the internal Dune HD player
- Added setting to force the stream to be checked by the internal Dune HD player (the ts:// prefix sent in the link) before playback. Playlist settings -> Additional options. Disabled by default. For links that are not recognized by the standard link detection algorithm
- Added checking the encoding of curved playlists which, according to the standard, should be in UTF8 encoding
- Fixed an error in generating descriptions in the "Changed Channels" category

### Version 3.3.480
- Added a setting to protect settings with a password from the main player menu.
- Improvement to support the new Dune HD Pro One 8K console.
- Support for CRD TV provider (https://crdtv.net/)

### Version 3.3.480
- Small clarifications for catchup="append" type archives

### Version 3.3.478
- Added setting to replace https links with http. After recent changes to Glanz. Disabled by default. But you need to take into account that not all stream providers support both protocols. The plugin doesn't do any transformations, it just replaces the text.
- Added a setting to protect settings with a password (in the additional settings of the plugin).

### Version 3.3.474
- Fixed bug with fuzzy EPG ID search in XMLTV source for Dune HD based on Android
- Removed forced clearing of the current source cache after changing the XMLTV source
- Added definition of the new Dune HD Pro One 8K Plus model

### Version 3.3.470
- Added RU TV provider (https://rutv.vip/)
- Added the ability to change the stream type for the Satq TV provider
- Fixed a bug in parsing titles for M3U media libraries
- Minor optimization of working with icon libraries
- Removed the EPG ID fuzzy search setting, now it is always used

### Version 3.3.464
- Added the ability to update icon libraries without restarting the player or plugin using the “yellow button”
- Changed some icons

### Version 3.3.462
- Added support for libraries for changing category icons. Thanks Xemu (https://forum.hdtv.ru/index.php?showtopic=19426) for his provided library. Anyone who wants to participate in adding libraries - write to the author

### Version 3.3.457
- Added Satq TV provider (https://satq.tv/)
- Lost support for setting the archive type (flussonic) in the provider configuration
- A playlist loading error was erroneously shown when adding a provider if the active provider was unable to load the playlist or had incorrect viewing data.

### Version 3.3.452
- Added KLI Media provider
- For files in the list of playlists/XMLTV sources, the corresponding icons are shown
- For well-known providers, their logos are included in the plugin
- Fixed showing an error message when changing provider viewing parameters
- Fixed detection of flussonic archive types for some links
- Fixed encoding of some types of UserAgent when transferring to internal player
- Fixed copying browsing history to another folder
- When loading the playlist for the first time, the XMLTV source from the playlist was not always picked up
- When deleting a domain in Edem, the changes were not applied immediately

### Version 3.3.442
- Added support for changing the stream in the provider settings for 1OTT, Glanz, IPTV Online, ITV Live, IPStream/iShara, LightIPTV, SharaClub, Sharavoz, TVIZI, TV Team, VipLime
- Added TVIZI NET provider
- Added the ability to change server for IPTV Online

### Version 3.2.438
- An attempt to speed up the responsiveness of the interface when using an XMLTV source. If the source of icons is a playlist, then downloading and indexing of XMLTV is carried out in the background.
- Minor changes to integrate the background indexing log into the main plugin log
- The archive link is generated only when the archive is launched. This made the playlist processing a little faster
- Updated translation

### Version 3.2.431
- Improved XMLTV parser. Performance increased from 2 to 3.5 times depending on the console
- Added verification of entered viewing data

### 3.2.426
- The movie was not deleted from the library’s viewing history
- Fixed plugin crash when changing server in provider account settings

### 3.2.422
- Fixed an error when restoring from a backup if the current playlist did not match the one stored in the backup.
- Corrected translation
- Fixed editing the current provider account. Settings name was lost

### 3.2.418
- Correct checking of provider configuration version
- Fixed a bug in importing playlist links from a link file
- The playlist loading error message was not shown in full
- The wrong plugin title was specified if there was an error loading the playlist

### Version 3.2.410
- Added support for JSON versions of EPG downloaded from the provider's server or EPG provider (epg.drm-play.com) for well-known IPTV providers (the same as in IPTV Channel Editor). For older consoles, I recommend switching to the faster JSON version. Updating the EPG in this case is entirely up to the server.
- For new Dune HD boxes for the XMLTV engine, SQLite is always used, for old ones based on Sigma processors - Classic
- The settings for the selected EPG engine are no longer global, but specific for each provider.
- To quickly change the engine, a new item has been added to the popup menu on the categories screen
- When selecting the JSON engine (Web server), the display of some settings is disabled ("Channel icon source", "EPG cache time", "EPG fuzzy search") since such information is not available to it.
- When choosing a JSON engine (Web server), channel icons are taken only from the playlist!
- For the 1cent provider, XMLTV sources are registered because the provider did not bother to register the correct links in the playlist.
- Slightly improved M3U parser for parsing the playlist title
- The script for collecting information about channel flows has been redesigned
- Added support for changing the server from the plugin for Antifriz/Cbilling, Filmax TV, SharaClub, Sharavoz, TV Club, Vidok
- Added a new item to the popup menu for editing the account parameters of the current provider
- Added support for changing playlist domain for Glanz
- Fixed a bug if all channels were hidden in a category
- Added minimal playlist checking when importing from a file or folder
- Added verification of the correctness of the xmltv source packed in zip
- Added check if playlist contains JTV EPG instead of XMLTV
- Fixed epg manager initialization error causing the plugin to crash in some cases
- Fixed error in determining channel ID for TV Club
- Fixed playlist link error on Filmax TV

### Version 3.1.372
- Again an error checking subscription information blocked access to the Media Library for Cbilling

### Version 3.1.370
- Added media library support for IPStream/iShare
- Fixed minor errors in updating filter/search screens for VOD
- For some providers, media library availability will be checked based on subscription information
- Improved display of subscription information for each provider that supports issuing subscription information
- Changed the icon for the 1ott provider
- Added the ability to control channel ID determination for regular playlists based on M3U attributes in the playlist settings. If the provider has not specified the correct attributes for the channel ID, then when the link changes, the channel ID changes. Now the plugin can specify which attributes it can use as a channel ID.

### Version 3.1.358
- Added the ability to change the media library icon
- An error checking subscription information blocked access to the Media Library for Cbilling

### Version 3.1.356
- Fixed a bug that prevented having different account settings for one provider
- Changelog was not copied into the plugin

### Version 3.1.355
- Added support for media libraries for Antifriz/Cbilling/Edem/Glanz/Sharaclub
- For edem, a new list import format. edem@ottkey|vportal_key
- Redesigned display of subscription information
- Added display of last download time of XMLTV source
- Added display of the current playlist/XMLTV source in the plugin settings
- Added the ability to change the current playlist/XMLTV source in the plugin settings (list editing)

### Version 3.1.341
- Removed the need to restart the plugin after restoring a backup
- Added support for media libraries in M3U format for Fox/Ping/101film/Smile providers

### Version 3.0.337
- For iEdem/iLook, the need to enter a domain has been removed
- Added the ability to select channel icons from a playlist or xmltv source
- For the Sharaclub provider, the ability to top up the balance via a QR code has been added
- For Light IPTV, the detection of channel IDs has been fixed

### Version 3.0.328
- Added support for popular providers, all that support IPTV Channel Editor
- Added the ability to hide a group of channels using ready-made templates and a custom string
- Added the ability to import provider account settings through a list of playlists using a special syntax (provider_id@login:password, provider_id@password, for iEdem/iLook edem@domain:ottkey). The provider ID can be viewed when adding a provider through the menu; it is indicated in parentheses. For example Fox IPTV (fox), Glanz (glanz), IPTV Online (iptvonline)
- Editing the playlist is called by the Ok button
- Added xmltv sources for providers that do not provide them in the playlist
- All downloads (playlists and xmltv sources) are done via https proxy script
- If there is a download error, more information is provided.
- Fixed a bug in the m3u parser that caused a memory leak
- Fixed error checking playlist cache and xmltv source
- Fixed a bug with handling install/update plugin events
- Work with categories and channels has been optimized so that the plugin slows down less
- Fixed an error parsing the channel name in the m3u playlist
- Fixed backup. The new version did not copy all settings
- Information about the video/audio stream is also written into the channel information (except for Homatics/Boxy)
- Forced recording of changes in the location of categories/channels, etc. using the STOP button
- Support displaying subscription information for Cbilling, TV Team, ITV Live, Sharaclub, Vidok
- Removed the 'Shutdown Dune HD' menu item. This still doesn't really work on Android based Dune HD.
- The provider's playlist parser was not initialized correctly after turning on the Dune HD
- Fixed minor errors in updating screens and NewUI
- Updated translation into English and German

### Version 2.4
- Corrected regular expressions for generating flussonic archives (relevant for YOSSO)
- Internal changes regarding the storage of settings and maximum portability of backups between media players.

### Version 2.3
- Erasing the User-Agent line in the settings resets it to the default value. So as not to make a separate button.
- Added additional intervals for XMLTV cache lifetime
- Minor optimization of unpacking XMLTV archives
- Items for updating the current playlist/XMLTV source have been added to the popup menu in the playlist/source selection sections
- Items for updating the current playlist/XMLTV source have been removed from the settings as unnecessary
- Added QR codes for donation in the plugin
- Fixed a bug with editing previously hidden categories that are no longer present in the playlist
- Fixed a bug with restoring hidden categories if there was only one category

### Version 2.2
- Optimization of indexing XMLTV sources. Indexing time has been reduced by an average of 10-15 seconds for different types of sources
- For the SQLite engine, the program can be available much earlier than the indexing of the XMLTV source is completed due to the fact that it is a database. For the classic engine - only after indexing is completed
- Configured fuzzy EPG search. Disabled by default. In early versions the algorithm was enabled, in later versions it was disabled because it slowed down the search. Now it's up to the user. Principle: if the epg id specified in the playlist is not found in the XMLTV source, the plugin tries to find data by channel name. Made specifically for home-made playlists, where the epg id is written crookedly and does not correspond to the XMLTV EPG source data. If the EPG ID is not in the playlist, the plugin always searches by channel name. In cases where the channel name does not correspond to the XMLTV source (hello Sharavoz), I can’t do anything, write to Sportloto.
- Using the User-Agent setting to download playlists and XMLTV sources
- Force the use of the User-Agent setting (if it is not the default) for threads, unless one is specified for them.
- EPG ID from the playlist is shown in the information in the channel description (when channels are displayed accordingly or using the Info button)
- Setting to enable the generation of a list of pseudo program guides (TV program 1/2, etc.) if the EPG ID for the channel is not found, but the archive is present (different from 0). Disabled by default.
- Scripts for downloading and indexing have been redesigned
- Disabled downloading of XMLTV EPG source immediately after adding
- Fixed not working disabling special categories
- Fixed a crash when trying to display an error
- Fixed display of some icons in the file selection window
- Fixed selection of files on SMB folders
- Fixed adding a link to a playlist or XMLTV EPG source
- Clarification of the xmltv source signature definition.
- Synchronization of code changes with IPTV Channel Editor

### Version 2.1
- Fixed a bug with setting the cache folder
- Fixed a bug with selecting an EPG source when switching playlist

### Version 2.0
- Solved the problem with https links to playlists/EPG sources
- Fixed sorting of channels in the 'All channels' category
- Added the ability to edit links to playlist/EPG source
- Added a new EPG cache management mode for Android consoles. For them, the new SQLite engine is selected by default. The classic mode creates a large number of files to manage the cache, the new one stores everything in one database. With the new mode, clearing the cache does not take much time. The new mode is not available on Sigma player, thanks to Dune HD for turning off sqlite support.
- Ability to select the cache mode in case you need to have a shared cache with older Dune HD boxes
- Restored the ability to reset wallpaper to default
- Fixed selection of picons for channels
- Correctly clearing settings after restoring from a backup
- The channel order was not saved after sorting or resetting the sorting

### Version 1.8
- Search is available within all groups using the Popup menu
- Ability to disable channel scaling for a playlist
- EPG indexing operation runs in the background, downloading is now faster, but EPG is not immediately available
- Allowed placement of EPG cache on network folders. I am not responsible for glitches, use at your own peril and risk
- For channels that have an archive, but do not have a program guide, an hourly list is shown
- Added support for the 'dune-params' attribute to the #EXTVLCOPT tag for the ability to assign dune_params to each channel
- Increased timeout for downloading XMLTV source
- Fixed indexing script for Homatics/Boxy

### Version 1.7
- The "Changed Channels" category is also available in NewUI.
- Added internal storage support for all Android-based Dune HD
- The missing menu item "Edit hidden channels" has been restored
- Fixed some icons
- Fixed localization files
- Fixed minor bugs

### Version 1.6
- New category "Changed channels". Shows added/removed changes from the last saved playlist. Changes are valid until the list of changed channels is cleared
- Additional checks for EPG downloads
- Corrected design of views for Favorites
- Enabled internal storage support for all androids

### Version 1.5
- When the "All Channels" group was disabled, the internal player stopped working
- Removed slight slowdown when starting a channel
- The design of the views has been corrected

### Version 1.4
- Changed the name of the menu item to restore hidden categories/channels
- Fixed sorting in the channel browser.

### Version 1.3
- Added internal storage support for Homatics/Boxy
- Added a separator in the menu for EPG sources from the playlist and external ones
- Added the ability to reset channel sorting in categories
- The EPG cache folder is always reset to default after restoring a backup!
- An incorrect plugin version was specified (error in the build script)
- Sorting channels into categories did not work

### Version 1.2
- The EPG update button in the settings did not work
- Changing the icon for Favorites and Browsing History did not work
- Resetting sorting did not update the screen

### Version 1.1
- The algorithm for working with external EPG sources has been reworked. Now they are global for the plugin.
- Quickly switch playlists/EPG sources using the popup menu
- Added display of the current playlist in the header of Classic UI or by Popup Menu in NewUI
- Added advanced logging setting for problem analysis.
- Setting up management of the browsing history storage folder has been moved to additional settings
- The setting for changing wallpaper has been moved to the interface settings
- Added the ability to create/restore a backup copy of settings
- Full paths to icons are not written in the settings for compatibility of transfer to another console
- Added the ability to set a name for the playlist or EPG source
- Hint in case of empty list of playlists or EPG sources changed for Homatics/Boxy
- Minor fixes to window views
- Archive delay setting did not work
- Fixed processing of the 'group-logo' attribute

### Version 1.0 (First Release)
- The plugin does not support Dune HD with firmware revision less than r11 (101/102/301/Lite 53D/Base/BD Prime, etc.)
- Added the ability to reset the sorting to the original one from the playlist
- Using network shares to import a playlist from a file or folder is disabled. Enabled only for import from link list
- Additional category display options
- Quickly change the playlist in the classic UI using the popup-menu
- Added a hint on how to add a playlist/xmltv source if the list is empty
- Allowed to change EPG cache location for Homatics/Boxy
- File names of category icons and wallpapers are now tied to the playlist to avoid mixing with other files
- Fixed updating the playlist settings screen
- Fixed broken browsing history
- Minor fixes and designs in NewUI

### Version 0.97 (beta)
- Added the ability to change the icon for categories: Favorites, Watch history, All channels
- Added preview of icons when selecting
- The square icons setting has been removed for the classic UI.
- Fixed processing of the 'group-logo' attribute
- Fixed a crash when selecting a category icon
- Fixed processing of the 'group-logo' attribute
- Fixed dune_params processing

### Version 0.96 (beta)
- Added detailed display of channel information
- The selected playlist was not saved

### Version 0.95 (beta)
- Added the ability to change the “wallpaper” of the plugin
- Added the ability to change the category icon
- Changed the scheme for saving settings (the plugin lost settings after a reboot)
- If the playlist does not have any data about the archive type, but the archive days attribute is present, then 'shift' is used
- Setting up internal Dune HD player for .ts .mp4 streams
- The scaling setting is shown in a separate menu
- NewUI context menu allows you to change the proportions of icons.
- The 'Use square icons' setting is only available for NewUI.
- The playlist or xmltv source in the settings shows only the file name (for now it’s necessary)
- Fixed error in determining the 'default' archive type
- Fixed crashes in some cases.

### Version 0.93 (beta)
- Added remembering to use an external player for each channel
- Change history was not recorded in the plugin

### Version 0.92 (beta)
- Added information about channel scaling
- Fixed a bug with displaying files when selecting a playlist or xmlt
- Fixed crashes in some situations
- Fixed display of dune_params

### Version 0.91 (beta)
- Reworked m3u parser to support additional tags
- Added information about the number of archive days in the channel information
- Added support for custom User-Agent for downloading playlists and playing channels
- Added support for dune_params (special parameters for playing channels)
- Added support for #EXTHTTP and #EXTVLCOPT tags for using User-Agent
- Added support for the 'group-logo' attribute to define a group icon
- Colored buttons are disabled depending on the state of the list
- EPG font size setting was not saved
- EPG cache lifetime setting was not saved
- Fixed translation string for SMB settings
- Fixed plugin crash if a channel was removed from the playlist
