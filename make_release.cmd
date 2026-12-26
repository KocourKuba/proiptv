@echo off
rem Builds the plugin package and publishes the release.
rem Usage: make_release.cmd [debug]
rem   without arguments: asks for the release. "Y" - build, commit the changelogs (if they are not committed),
rem     tag, push, upload to the server, telegram post (post.txt, post.html). "N" - only build the package
rem   debug: only build the debug package
setlocal
cd /d "%~dp0"

if not defined PHP_BIN set PHP_BIN=C:\php\php8.5\php.exe
if not exist "%PHP_BIN%" set PHP_BIN=php

set CHANGELOG_EN=build/changelog.english.md
set CHANGELOG_RU=build/changelog.russian.md

set /p VERSION=<build\version.txt
for /f "delims=" %%a in ('git rev-list --count HEAD') do @set BUILD=%%a

set RELEASE=
set COMMIT=
if "%~1" == "debug" goto :build

choice /T 5 /D N /M "Release (commit changelog, tag, push, upload)"
if ERRORLEVEL 2 goto :build

set RELEASE=1
call :check_release
if errorlevel 1 (
  echo release aborted, nothing was changed
  exit /b 1
)

:build
set TAG=%VERSION%.%BUILD%

rem the version of the unreleased changelog section is updated here
"%PHP_BIN%" -f build\make_update.php %VERSION% %BUILD% %1
if errorlevel 1 (
  echo build failed
  call :cleanup
  exit /b 1
)

del dune_plugin_proiptv.zip >nul 2>&1

pushd dune_plugin
7z a ..\dune_plugin_proiptv.zip >nul
set ZIP_RESULT=%ERRORLEVEL%
popd

call :cleanup

if not %ZIP_RESULT% equ 0 (
  echo 7z failed
  exit /b 1
)

echo copy to Diskstation
copy /Y dune_plugin_proiptv.zip \\DISKSTATION\Downloads\ >nul
echo.

if not defined RELEASE exit /b 0

call "%~dp0update_desc_parser.cmd"
if errorlevel 1 (
  echo desc parser check failed, release aborted
  exit /b 1
)

if not defined COMMIT goto :push

echo commit changelog
git commit -m "Changelog" -- %CHANGELOG_EN% %CHANGELOG_RU%
if errorlevel 1 (
  echo ERROR: commit failed, release aborted
  exit /b 1
)

set COUNT=
for /f "delims=" %%a in ('git rev-list --count HEAD') do @set COUNT=%%a
if not "%COUNT%" == "%BUILD%" (
  echo ERROR: commits count %COUNT% does not match the build %BUILD%, release aborted
  exit /b 1
)

:push
echo create GIT tag
git tag %TAG%
if errorlevel 1 (
  echo ERROR: can't create tag %TAG%, release aborted
  exit /b 1
)

git push --atomic --tags -- "origin" master:master
if errorlevel 1 (
  echo ERROR: push failed, release aborted. Local tag %TAG% is removed, run the script again to retry
  git tag -d %TAG% >nul
  exit /b 1
)

copy /Y .\dune_plugin_proiptv.zip .\dune_plugin_proiptv.%TAG%.zip >nul
copy /Y .\build\providers_%VERSION%.json .\providers_%VERSION%.json >nul
echo.

echo upload to server
set /p CREDS=<creds.txt
"C:\Program Files (x86)\WinSCP\WinSCP.com" ^
  /log="%~dp0WinSCP.log" /ini=nul ^
  /command ^
    "open %CREDS%" ^
	"cd update/current" ^
	"put update_proiptv.tar.gz" ^
	"put update_proiptv.xml" ^
	"cd ../archive" ^
	"put dune_plugin_proiptv.%TAG%.zip" ^
	"cd ../../config" ^
	"put providers_%VERSION%.json" ^
	"put %DESC_PARSER_FILE%" ^
    "exit"

set WINSCP_RESULT=%ERRORLEVEL%
if %WINSCP_RESULT% equ 0 (
  echo Success
  del .\dune_plugin_proiptv.zip >nul 2>&1
  del .\update_proiptv.xml >nul 2>&1
) else (
  echo Error
)

del .\providers_%VERSION%.json >nul 2>&1
del .\%DESC_PARSER_FILE% >nul 2>&1
del .\dune_plugin_proiptv.%TAG%.zip >nul 2>&1

if not %WINSCP_RESULT% equ 0 exit /b %WINSCP_RESULT%

echo.
"%PHP_BIN%" -f build\make_post.php %TAG%
if errorlevel 1 (
  echo ERROR: release %TAG% is published, but the telegram post is not created
  exit /b 1
)

rem the package for the link in the post is built by the GitHub workflow after the push
echo wait for the GitHub release
curl -s -f -L -I -o nul --retry 20 --retry-delay 15 --retry-all-errors https://github.com/KocourKuba/proiptv/releases/download/%TAG%/dune_plugin_proiptv.%TAG%.zip
if errorlevel 1 (
  echo WARNING: no package in the GitHub release %TAG% yet, check the workflow before posting
) else (
  echo release %TAG% is done
)

exit /b 0

rem Checks that the release is possible, sets BUILD of the release and COMMIT if the changelogs must be committed
:check_release
set BRANCH=
for /f "delims=" %%a in ('git rev-parse --abbrev-ref HEAD') do @set BRANCH=%%a
if not "%BRANCH%" == "master" (
  echo ERROR: current branch is %BRANCH%, a release is made from master
  exit /b 1
)

set OTHER=
for /f "delims=" %%a in ('git status --porcelain -uno -- . ":(exclude)%CHANGELOG_EN%" ":(exclude)%CHANGELOG_RU%"') do @set OTHER=1
if defined OTHER (
  echo ERROR: there are uncommitted changes besides the changelogs:
  git status --short -uno
  exit /b 1
)

for /f "delims=" %%a in ('git status --porcelain -uno -- %CHANGELOG_EN% %CHANGELOG_RU%') do @set COMMIT=1
if defined COMMIT set /a BUILD+=1
set TAG=%VERSION%.%BUILD%

set /a ODD=BUILD %% 2
if %ODD% equ 1 (
  echo WARNING: build of the new version %TAG% is odd, one more commit is needed before the release
  exit /b 1
)

call :check_section %CHANGELOG_EN%
if errorlevel 1 exit /b 1
call :check_section %CHANGELOG_RU%
if errorlevel 1 exit /b 1

set TAG_EXISTS=

git rev-parse -q --verify refs/tags/%TAG% >nul 2>&1
if not errorlevel 1 (
  echo ERROR: local tag %TAG% already exists
  echo   delete it: git tag -d %TAG%
  set TAG_EXISTS=1
)

git ls-remote --exit-code --tags origin refs/tags/%TAG% >nul 2>&1
set LS_RESULT=%ERRORLEVEL%
if %LS_RESULT% equ 0 (
  echo ERROR: remote tag %TAG% already exists
  echo   delete it: git push origin --delete refs/tags/%TAG%
  set TAG_EXISTS=1
) else if not %LS_RESULT% equ 2 (
  echo ERROR: can't read remote tags, exit code %LS_RESULT%
  exit /b 1
)

if defined TAG_EXISTS exit /b 1

if defined COMMIT (
  echo release %TAG%, changelogs will be committed
) else (
  echo release %TAG%, nothing to commit
)
exit /b 0

rem The topmost changelog section must not be a released one
:check_section
set TOP=
for /f "tokens=3" %%a in ('findstr /B /C:"### " "%~f1"') do @if not defined TOP set TOP=%%a
if not defined TOP (
  echo ERROR: no version header in %~1
  exit /b 1
)
git rev-parse -q --verify refs/tags/%TOP% >nul 2>&1
if errorlevel 1 exit /b 0
if "%TOP%" == "%TAG%" exit /b 0
echo ERROR: the topmost section %TOP% of %~1 is already released, add a section for the new version
exit /b 1

:cleanup
del dune_plugin\changelog*.md   >nul 2>&1
del dune_plugin\providers*.json >nul 2>&1
goto :EOF
