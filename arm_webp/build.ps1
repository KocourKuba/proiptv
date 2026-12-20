# Build the webp -> jpeg converter and install it into dune_plugin/bin/webp2jpg.
#
# Why it exists: firmware older than r25 cannot show webp images, and media libraries such as
# TV Team give their posters in webp only. On that firmware (Dune boxes, not the ATV app) the
# plugin points the poster urls at www/cgi-bin/webp, which downloads the poster and converts it
# with this tool. The firmware ffmpeg has no webp decoder and php has no GD.
#
# Target: armeabi-v7a, API 24, NEON - same as arm_indexer (Dune8K armv8l and Dune4K armv7l, both
# 32-bit ARM Android 11 / 9). libwebp (decoder only) is compiled in; stb_image_write.h (public
# domain, v1.19) is kept in this folder.
#
# Toolchain: Windows Android NDK r21e (shared with arm_indexer) + libwebp sources pinned to 1.5.0.
# -Setup downloads what is missing into %LOCALAPPDATA%\Android\Sdk.
#
# Usage (PowerShell 7):
#     pwsh -NoProfile -File arm_webp/build.ps1             # build with the installed toolchain
#     pwsh -NoProfile -File arm_webp/build.ps1 -Check      # only report what is missing (exit 1 if not ready)
#     pwsh -NoProfile -File arm_webp/build.ps1 -Setup      # download what is missing, then build
#     ... [-Ndk <ndk_dir>] [-Webp <libwebp_source_dir>]
#
# arm_webp/build/ is scratch (gitignored) and is wiped on every build.
param(
    [switch]$Check,
    [switch]$Setup,
    [string]$Ndk,
    [string]$Webp
)
$ErrorActionPreference = 'Stop'

$Arm    = $PSScriptRoot
$Repo   = (Resolve-Path (Join-Path $Arm '..')).Path
$Build  = Join-Path $Arm 'build'
$OutBin = Join-Path $Repo 'dune_plugin\bin\webp2jpg'

$Api       = 24
$AbiTarget = "armv7a-linux-androideabi$Api"

$NdkRev      = '21.4.7075529'   # = r21e
$NdkUrl      = 'https://dl.google.com/android/repository/android-ndk-r21e-windows-x86_64.zip'
$SdkRoot     = Join-Path $env:LOCALAPPDATA 'Android\Sdk'
$WebpVersion = '1.5.0'
$WebpUrl     = "https://github.com/webmproject/libwebp/archive/refs/tags/v$WebpVersion.tar.gz"
if (-not $Ndk)  { $Ndk  = Join-Path $SdkRoot "ndk\$NdkRev" }
if (-not $Webp) { $Webp = Join-Path $SdkRoot "libwebp-$WebpVersion" }

$Tc    = Join-Path $Ndk 'toolchains\llvm\prebuilt\windows-x86_64\bin'
$Clang = Join-Path $Tc 'clang.exe'
$Tar   = Join-Path $env:SystemRoot 'System32\tar.exe'   # bsdtar; a Git Bash PATH puts GNU tar first, which reads C: as a host
$Strip = Join-Path $Tc 'llvm-strip.exe'

function Get-WebpVersion([string]$dir) {
    $h = Join-Path $dir 'src\dec\vp8i_dec.h'
    if (-not (Test-Path $h)) { return $null }
    $v = @('MAJ', 'MIN', 'REV') | ForEach-Object {
        $m = Select-String -Path $h -Pattern "#define DEC_${_}_VERSION\s+(\d+)" | Select-Object -First 1
        if ($m) { $m.Matches[0].Groups[1].Value } else { '?' }
    }
    return ($v -join '.')
}
function Get-Archive([string]$url, [string]$dest) {
    & curl.exe -sS -L --fail -C - -A 'Mozilla/5.0' -o $dest $url
    if ($LASTEXITCODE -ne 0) { throw "download failed ($LASTEXITCODE): $url" }
}

$missing = $false

# ---- NDK (the same one arm_indexer uses)
if ((Test-Path $Clang) -and (Test-Path $Strip)) {
    Write-Output "ndk:     ok ($Ndk)"
} elseif ($Setup) {
    $parent = Split-Path $Ndk -Parent
    New-Item -ItemType Directory -Force $parent | Out-Null
    $zip = Join-Path $parent 'android-ndk-r21e-windows-x86_64.zip'
    Write-Output "ndk:     downloading $NdkUrl"
    Get-Archive $NdkUrl $zip
    Write-Output 'ndk:     unpacking'
    $tmp = Join-Path $parent '_unpack'
    if (Test-Path $tmp) { Remove-Item -Recurse -Force $tmp }
    & $Tar -xf $zip -C (New-Item -ItemType Directory -Force $tmp).FullName
    if ($LASTEXITCODE -ne 0) { throw 'unpacking the NDK failed' }
    if (Test-Path $Ndk) { Remove-Item -Recurse -Force $Ndk }
    Move-Item (Join-Path $tmp 'android-ndk-r21e') $Ndk
    Remove-Item -Recurse -Force $tmp
    Remove-Item -Force $zip
    if (-not (Test-Path $Clang)) { throw "NDK unpacked but $Clang is missing" }
    Write-Output "ndk:     installed ($Ndk)"
} else {
    Write-Output "ndk:     MISSING ($Clang)"
    $missing = $true
}

# ---- libwebp sources, pinned
if ((Get-WebpVersion $Webp) -eq $WebpVersion) {
    Write-Output "libwebp: ok ($Webp, $WebpVersion)"
} elseif ($Setup) {
    $parent = Split-Path $Webp -Parent
    New-Item -ItemType Directory -Force $parent | Out-Null
    $tgz = Join-Path $parent "libwebp-$WebpVersion.tar.gz"
    Write-Output "libwebp: downloading $WebpUrl"
    Get-Archive $WebpUrl $tgz
    if (Test-Path $Webp) { Remove-Item -Recurse -Force $Webp }
    & $Tar -xzf $tgz -C $parent
    if ($LASTEXITCODE -ne 0) { throw 'unpacking libwebp failed' }
    Remove-Item -Force $tgz
    if ((Get-WebpVersion $Webp) -ne $WebpVersion) { throw "libwebp $WebpVersion not in $Webp" }
    Write-Output "libwebp: installed ($Webp)"
} else {
    Write-Output "libwebp: MISSING ($Webp $WebpVersion)"
    $missing = $true
}

# ---- LF check of the sources
foreach ($f in 'webp2jpg.c', 'stb_image_write.h') {
    if ([System.IO.File]::ReadAllText((Join-Path $Arm $f)).Contains("`r")) {
        Write-Output "WARNING: CR line endings in arm_webp\$f - convert to LF"
    }
}

if ($Check) {
    if ($missing) { Write-Output 'not ready - run with -Setup'; exit 1 }
    Write-Output 'ready to build'; exit 0
}
if ($missing) { throw 'prerequisites missing - run with -Setup' }

# ---- build in a clean arm_webp/build
$oldSum = 'none'
if (Test-Path $OutBin) { $oldSum = (Get-FileHash -Algorithm SHA1 $OutBin).Hash.ToLower() }

if (Test-Path $Build) { Remove-Item -Recurse -Force $Build }
New-Item -ItemType Directory -Force $Build | Out-Null

# decoder part of libwebp only: dec/, the decoding dsp (C + NEON; the x86/mips files compile to
# nothing on ARM but are skipped anyway) and utils/ without the encoder helpers
$sources = @()
foreach ($d in 'dec', 'dsp', 'utils') {
    $sources += Get-ChildItem (Join-Path $Webp "src\$d") -Filter *.c | Where-Object {
        $_.Name -notmatch '(^enc|_enc|^cost|^ssim|_sse2|_sse41|_mips|_msa|^quant_levels_utils|^huffman_encode|^bit_writer|^palette)'
    } | ForEach-Object { $_.FullName }
}
$sources += (Join-Path $Arm 'webp2jpg.c')

$out = Join-Path $Build 'webp2jpg'
Write-Output "compiling webp2jpg for $AbiTarget ($($sources.Count) files)"
$clangArgs = @("--target=$AbiTarget", '-O2', '-mfpu=neon', '-ffunction-sections', '-fdata-sections',
        '-Wl,--gc-sections', "-I$Webp\src", "-I$Webp", "-I$Arm", '-o', $out) + $sources + @('-lm')
& $Clang @clangArgs 2>&1 | ForEach-Object { "$_" } | Where-Object { $_ -match 'error|webp2jpg\.c' }
if ($LASTEXITCODE -ne 0) { throw "clang failed ($LASTEXITCODE)" }
& $Strip $out
if ($LASTEXITCODE -ne 0) { throw "llvm-strip failed ($LASTEXITCODE)" }

Copy-Item -Force $out $OutBin

# ---- verify: ELF32 (byte 4 = 1), little endian, e_machine 0x28 (ARM), bionic interpreter
$bytes = [System.IO.File]::ReadAllBytes($OutBin)
$elfOk = $bytes[0] -eq 0x7f -and $bytes[1] -eq 0x45 -and $bytes[2] -eq 0x4c -and $bytes[3] -eq 0x46 -and
         $bytes[4] -eq 1 -and $bytes[5] -eq 1 -and $bytes[18] -eq 0x28 -and $bytes[19] -eq 0
$linkerOk = [System.Text.Encoding]::ASCII.GetString($bytes).Contains('/system/bin/linker')
$newSum = (Get-FileHash -Algorithm SHA1 $OutBin).Hash.ToLower()

Write-Output ''
Write-Output "installed: $OutBin"
Write-Output "check:  ELF32 LE ARM = $elfOk, bionic /system/bin/linker = $linkerOk, libwebp $WebpVersion"
Write-Output "size:   $($bytes.Length) bytes"
Write-Output "sha1:   $oldSum -> $newSum"
if ($oldSum -eq $newSum) { Write-Output 'note:   binary unchanged' }
if (-not ($elfOk -and $linkerOk)) { throw 'the installed file is not a 32-bit ARM Android executable' }
