/*
 * webp2jpg - convert a webp image (stdin) to jpeg (stdout).
 *
 * Why it exists: firmware older than r25 cannot show webp images, and some media libraries
 * (TV Team) give their posters in webp only. The plugin's www/cgi-bin/webp downloads the
 * poster with the firmware curl, pipes it through this tool and caches the jpeg; the plugin
 * points the poster urls at that cgi on such firmware. Neither the firmware ffmpeg nor php
 * (no GD) can decode webp.
 *
 * usage: webp2jpg [-q quality] < in.webp > out.jpg
 *   -q N  jpeg quality 1..100 (default 85)
 * Exit code 0 on success; nothing is written to stdout on any error.
 *
 * Built by arm_webp/build.ps1 against libwebp (decoder only) and stb_image_write.h.
 */
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include "webp/decode.h"

#define STB_IMAGE_WRITE_IMPLEMENTATION
#define STBI_WRITE_NO_STDIO
#include "stb_image_write.h"

/* a poster is tens of kilobytes; refuse anything absurd instead of eating the box's memory */
#define MAX_INPUT_SIZE (16 * 1024 * 1024)
#define MAX_INPUT_PIXELS (16 * 1024 * 1024)

static void write_out(void *ctx, void *data, int size)
{
    fwrite(data, 1, (size_t)size, (FILE *)ctx);
}

int main(int argc, char **argv)
{
    int quality = 85, i, w, h, ok;
    unsigned char *buf = NULL, *rgb;
    size_t len = 0, cap = 0, n;

    for (i = 1; i < argc; i++) {
        if (!strcmp(argv[i], "-q") && i + 1 < argc) {
            quality = atoi(argv[++i]);
            if (quality < 1 || quality > 100) quality = 85;
        }
    }

    for (;;) {
        if (len == cap) {
            unsigned char *nb;
            if (cap >= MAX_INPUT_SIZE) { fputs("webp2jpg: input too large\n", stderr); return 2; }
            cap = cap ? cap * 2 : 65536;
            if (!(nb = realloc(buf, cap))) { fputs("webp2jpg: out of memory\n", stderr); return 3; }
            buf = nb;
        }
        n = fread(buf + len, 1, cap - len, stdin);
        if (!n) break;
        len += n;
    }

    if (!len || !WebPGetInfo(buf, len, &w, &h)) { fputs("webp2jpg: not a webp image\n", stderr); return 4; }
    if ((long long)w * h > MAX_INPUT_PIXELS) { fputs("webp2jpg: image too large\n", stderr); return 2; }

    /* jpeg has no alpha; posters have none either */
    rgb = WebPDecodeRGB(buf, len, &w, &h);
    free(buf);
    if (!rgb) { fputs("webp2jpg: decode failed\n", stderr); return 5; }

    ok = stbi_write_jpg_to_func(write_out, stdout, w, h, 3, rgb, quality);
    WebPFree(rgb);
    if (!ok || fflush(stdout) != 0) { fputs("webp2jpg: write failed\n", stderr); return 6; }
    return 0;
}
