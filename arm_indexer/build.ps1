# Build the native XMLTV indexer and install it into dune_plugin/bin/xmltv_indexer.
#
# Why it exists: php on the Dune boxes is built with 32-bit integers, so it cannot fseek() past
# 2Gb. A source larger than that is partly unreachable to the php indexer no matter how it is
# written. This tool is the same indexing algorithm compiled with _FILE_OFFSET_BITS=64, so it
# addresses the whole file; the plugin uses it as the primary indexer and falls back to its own
# capped scan when the binary is not installed or cannot run.
#
# Target: armeabi-v7a, API 24. Both test boxes are 32-bit ARM Android running php 5.3.6 and
# sqlite 3.7.4, so one build serves both:
#     Dune8K  Android 11, armv8l (ARMv8 core, 32-bit userland)
#     Dune4K  Android 9,  armv7l
# API 24 is the floor, not 21: with _FILE_OFFSET_BITS=64 bionic marks fseeko/ftello as
# __INTRODUCED_IN(24), and at 21 they are not declared at all - the compiler then passes the
# 64-bit offset as an int, which defeats the whole point. Both devices are API 28/30.
# sqlite is linked statically (pinned 3.45.3) so the tool does not depend on the device's own 3.7.4.
#
# Toolchain: Windows Android NDK r21e + the sqlite amalgamation. -Setup downloads both into
# %LOCALAPPDATA%\Android\Sdk (NDK ~1 Gb from dl.google.com, kept as a cache for later builds).
#
# Usage (PowerShell 7):
#     pwsh -NoProfile -File arm_indexer/build.ps1             # build with the installed toolchain
#     pwsh -NoProfile -File arm_indexer/build.ps1 -Check      # only report what is missing (exit 1 if not ready)
#     pwsh -NoProfile -File arm_indexer/build.ps1 -Setup      # download what is missing, then build
#     ... [-Ndk <ndk_dir>] [-Sqlite <sqlite_amalgamation_dir>]
#
# arm_indexer/build/ is scratch (gitignored) and is wiped on every build.
param(
    [switch]$Check,
    [switch]$Setup,
    [string]$Ndk,
    [string]$Sqlite
)
$ErrorActionPreference = 'Stop'

$Arm    = $PSScriptRoot
$Repo   = (Resolve-Path (Join-Path $Arm '..')).Path
$Build  = Join-Path $Arm 'build'
$OutBin = Join-Path $Repo 'dune_plugin\bin\xmltv_indexer'

$Api       = 24
$AbiTarget = "armv7a-linux-androideabi$Api"
# sqlite options: no threads, no extensions, nothing the indexer does not use
$SqliteFlags = @(
    '-DSQLITE_OMIT_LOAD_EXTENSION',
    '-DSQLITE_THREADSAFE=0',
    '-DSQLITE_DEFAULT_MEMSTATUS=0',
    '-DSQLITE_OMIT_DEPRECATED',
    '-DSQLITE_OMIT_PROGRESS_CALLBACK',
    '-DSQLITE_OMIT_SHARED_CACHE',
    '-DSQLITE_ENABLE_LOCKING_STYLE=0'
)

$NdkRev    = '21.4.7075529'   # = r21e
$NdkUrl    = 'https://dl.google.com/android/repository/android-ndk-r21e-windows-x86_64.zip'
$SdkRoot   = Join-Path $env:LOCALAPPDATA 'Android\Sdk'
$SqName    = 'sqlite-amalgamation-3450300'
$SqUrl     = "https://www.sqlite.org/2024/$SqName.zip"
$SqVersion = '3.45.3'
if (-not $Ndk)    { $Ndk    = Join-Path $SdkRoot "ndk\$NdkRev" }
if (-not $Sqlite) { $Sqlite = Join-Path $SdkRoot $SqName }

$Tc    = Join-Path $Ndk 'toolchains\llvm\prebuilt\windows-x86_64\bin'
$Clang = Join-Path $Tc 'clang.exe'
$Tar   = Join-Path $env:SystemRoot 'System32\tar.exe'   # bsdtar; a Git Bash PATH puts GNU tar first, which reads C: as a host
$Strip = Join-Path $Tc 'llvm-strip.exe'

function Get-SqVersion([string]$dir) {
    $h = Join-Path $dir 'sqlite3.h'
    if (-not (Test-Path $h)) { return $null }
    $m = Select-String -Path $h -Pattern '#define SQLITE_VERSION\s+"([^"]+)"' | Select-Object -First 1
    if ($m) { return $m.Matches[0].Groups[1].Value } else { return $null }
}
function Get-Zip([string]$url, [string]$dest) {
    # curl.exe: resumable, far faster than Invoke-WebRequest for a 1 Gb file
    & curl.exe -sS -L --fail -C - -A 'Mozilla/5.0' -o $dest $url
    if ($LASTEXITCODE -ne 0) { throw "download failed ($LASTEXITCODE): $url" }
}

$missing = $false

# ---- NDK
if ((Test-Path $Clang) -and (Test-Path $Strip)) {
    Write-Output "ndk:    ok ($Ndk)"
} elseif ($Setup) {
    $parent = Split-Path $Ndk -Parent
    New-Item -ItemType Directory -Force $parent | Out-Null
    $zip = Join-Path $parent 'android-ndk-r21e-windows-x86_64.zip'
    Write-Output "ndk:    downloading $NdkUrl"
    Get-Zip $NdkUrl $zip
    Write-Output 'ndk:    unpacking'
    $tmp = Join-Path $parent '_unpack'
    if (Test-Path $tmp) { Remove-Item -Recurse -Force $tmp }
    & $Tar -xf $zip -C (New-Item -ItemType Directory -Force $tmp).FullName
    if ($LASTEXITCODE -ne 0) { throw 'unpacking the NDK failed' }
    if (Test-Path $Ndk) { Remove-Item -Recurse -Force $Ndk }
    Move-Item (Join-Path $tmp 'android-ndk-r21e') $Ndk
    Remove-Item -Recurse -Force $tmp
    Remove-Item -Force $zip
    if (-not (Test-Path $Clang)) { throw "NDK unpacked but $Clang is missing" }
    Write-Output "ndk:    installed ($Ndk)"
} else {
    Write-Output "ndk:    MISSING ($Clang)"
    $missing = $true
}

# ---- sqlite amalgamation, pinned to 3.45.3 (the build wipes arm_indexer/build, so it is kept outside)
if ((Get-SqVersion $Sqlite) -eq $SqVersion -and (Test-Path (Join-Path $Sqlite 'sqlite3.c'))) {
    Write-Output "sqlite: ok ($Sqlite, $SqVersion)"
} elseif ($Setup) {
    New-Item -ItemType Directory -Force $Sqlite | Out-Null
    if ((Get-SqVersion $Build) -eq $SqVersion -and (Test-Path (Join-Path $Build 'sqlite3.c'))) {
        Write-Output "sqlite: copying the $SqVersion amalgamation left in arm_indexer\build"
        Copy-Item (Join-Path $Build 'sqlite3.c'), (Join-Path $Build 'sqlite3.h') $Sqlite
    } else {
        Write-Output "sqlite: downloading $SqUrl"
        $zip = Join-Path (Split-Path $Sqlite -Parent) "$SqName.zip"
        Get-Zip $SqUrl $zip
        & $Tar -xf $zip -C (Split-Path $Sqlite -Parent)
        Remove-Item -Force $zip
    }
    if ((Get-SqVersion $Sqlite) -ne $SqVersion) { throw "sqlite $SqVersion not in $Sqlite" }
    Write-Output "sqlite: installed ($Sqlite)"
} else {
    Write-Output "sqlite: MISSING ($Sqlite\sqlite3.c $SqVersion)"
    $missing = $true
}

# ---- LF check of the source
if ([System.IO.File]::ReadAllText((Join-Path $Arm 'xmltv_indexer.c')).Contains("`r")) {
    Write-Output 'WARNING: CR line endings in arm_indexer\xmltv_indexer.c - convert to LF'
}

if ($Check) {
    if ($missing) { Write-Output 'not ready - run with -Setup'; exit 1 }
    Write-Output 'ready to build'; exit 0
}
if ($missing) { throw 'prerequisites missing - run with -Setup (downloads ~1 Gb NDK)' }

# ---- build in a clean arm_indexer/build
$oldSum = 'none'
if (Test-Path $OutBin) { $oldSum = (Get-FileHash -Algorithm SHA1 $OutBin).Hash.ToLower() }

if (Test-Path $Build) { Remove-Item -Recurse -Force $Build }
New-Item -ItemType Directory -Force $Build | Out-Null
Copy-Item (Join-Path $Arm 'xmltv_indexer.c') $Build
Copy-Item (Join-Path $Sqlite 'sqlite3.c'), (Join-Path $Sqlite 'sqlite3.h') $Build

$out = Join-Path $Build 'xmltv_indexer'
Write-Output "compiling xmltv_indexer for $AbiTarget"
Push-Location $Build
try {
    $clangArgs = @("--target=$AbiTarget", '-O2', '-Wall', '-D_FILE_OFFSET_BITS=64') + $SqliteFlags +
            @('xmltv_indexer.c', 'sqlite3.c', '-o', 'xmltv_indexer', '-lm')
    & $Clang @clangArgs 2>&1 | ForEach-Object { "$_" } | Where-Object { $_ -notmatch '^sqlite3\.c:' -or $_ -match 'error' }
    if ($LASTEXITCODE -ne 0) { throw "clang failed ($LASTEXITCODE)" }
    & $Strip 'xmltv_indexer'
    if ($LASTEXITCODE -ne 0) { throw "llvm-strip failed ($LASTEXITCODE)" }
} finally { Pop-Location }

Copy-Item -Force $out $OutBin

# ---- verify: ELF32 (byte 4 = 1), little endian, e_machine 0x28 (ARM), bionic interpreter, sqlite inside
$bytes = [System.IO.File]::ReadAllBytes($OutBin)
$elfOk = $bytes[0] -eq 0x7f -and $bytes[1] -eq 0x45 -and $bytes[2] -eq 0x4c -and $bytes[3] -eq 0x46 -and
         $bytes[4] -eq 1 -and $bytes[5] -eq 1 -and $bytes[18] -eq 0x28 -and $bytes[19] -eq 0
$text = [System.Text.Encoding]::ASCII.GetString($bytes)
$linkerOk = $text.Contains('/system/bin/linker')
$sqOk = $text.Contains($SqVersion)
$newSum = (Get-FileHash -Algorithm SHA1 $OutBin).Hash.ToLower()

Write-Output ''
Write-Output "installed: $OutBin"
Write-Output "check:  ELF32 LE ARM = $elfOk, bionic /system/bin/linker = $linkerOk, sqlite $SqVersion inside = $sqOk"
Write-Output "size:   $($bytes.Length) bytes"
Write-Output "sha1:   $oldSum -> $newSum"
if ($oldSum -eq $newSum) { Write-Output 'note:   binary unchanged' }
if (-not ($elfOk -and $linkerOk)) { throw 'the installed file is not a 32-bit ARM Android executable' }
if (-not $sqOk) { Write-Output "WARNING: sqlite version string $SqVersion not found in the binary" }
