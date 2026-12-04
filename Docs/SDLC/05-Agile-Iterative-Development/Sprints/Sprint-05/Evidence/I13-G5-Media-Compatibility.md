# Bounded media playback, keyboard and reflow checks

Closeout update, 2026-12-04: [Sprint 05 closeout](Sprint-05-Closeout.md) credits
these merged observations for shared-shell and private-media component acceptance.
The historical whole-G5 caveat remains; release-wide checks stay #26 and actual
submitted-set/sharing obligations stay #16/#40/#15.

Candidate: merged main `dedd6d4e59f408c0458d2f072354bd3d8d2ebdf6` (PR #101). Checked 2026-12-03 in local Docker Core, using the existing synthetic demo account. [Merged-revision CI](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/47073241595) passed. This evidence-only change does not modify production code or add tests that duplicate implementation.

## Executed matrix

| Check | Actual observation | Result |
| --- | --- | --- |
| MP3 full playback | Uploaded synthetic 4-second stereo tone; Space on the native media element started playback. Later `ended=true`, `currentTime=4`, `duration=4`, no media error | Pass in the in-app browser |
| H.264/AAC MP4 full playback | Synthetic 320×180, 10-fps, 4-second blue video with tone; visible native Play started playback; `ended=true`, `currentTime=duration=4`. Space on the focused native Play button restarted it | Pass for completion and keyboard replay |
| VP9/Opus WebM full playback | Synthetic 320×180 green video with tone; native Play followed by Space paused at 0.010082 seconds. Tab reached the native timeline; Right moved to 0.050162 and Left back to 0.010082 while paused. Resumed playback later reached `ended=true`, `currentTime=duration=4.008`, no error | Pass for completion, keyboard pause/seek and resume |
| Keyboard validation feedback | Enter submitted an unsupported HTTPS video host; the library exposed an alert: “Choose a supported YouTube watch, short or share URL.” Inputs became available again; no link was saved | Pass |
| Narrow navigation / bypass | At **observed 320 CSS pixels**, Enter expanded the native Workspace menu summary. Enter on Skip to content focused `workspace-main`; the next Tab focused All resume drafts | Pass |
| Narrow selection / movement / save | At 320 pixels, Space selected the three tone fixtures; Enter moved file 1 down, moved it back up, and saved the private draft. Success feedback appeared. Reload retained the original ten files, the three new files and the existing YouTube selection | Pass |
| Narrow focus / light mode | Tab from Move down reached Remove selected file 1; a solid visible focus outline surrounded it. Screenshot confirmed readable, wrapping controls and no horizontal overflow | Bounded visual pass |
| Narrow library / light mode | At observed 320 pixels, Tab from File focused Content language. Screenshot showed the file input, select and upload action within the viewport; no horizontal overflow | Pass for this surface |
| Additional library width | Requested 390×844; observed width **391**, no horizontal overflow | Pass at observed 391; not an exact 390 claim |
| Actual Chrome 200% zoom | Native Chrome menu showed original 100%; native zoom shortcut changed the browser control to **Zoom: 200%**. Observed viewport 692 CSS pixels, device-pixel ratio 2.775000095; no horizontal overflow | Pass for actual zoom, separate from viewport reflow |
| Keyboard draft at 200% | Skip focused `workspace-main`; Enter expanded Workspace menu; Space toggled the task-owned MP3 selection off and on; Enter reordered and restored the first file, then saved. Status confirmed success; reload preserved thirteen files plus YouTube | Pass |
| Focus / library at 200% | Light-mode screenshot showed a solid focus outline on Remove selected file 1 with readable controls. Library File → Tab focused Content language; Enter submitted the unsupported provider and exposed its meaningful alert. Both surfaces had no horizontal overflow | Pass for tested controls |
| Restore state | Dark appearance restored, temporary viewport reset, temporary QA tabs closed. Existing user resumes/profile/files retained | Pass |

The saved QA draft is `01a23af4-0c69-777c-bf73-4227bcc0fd11`. New synthetic artifacts: MP3 `01a23b3f-4322-795c-94bb-dd6fe65c77c2` (65,036 bytes), MP4 `01a23b3f-459e-7a49-8f8b-606a7c4bc3df` (39,664 bytes), WebM `01a23b3f-47f7-750e-b3a5-78d3b724f17e` (41,727 bytes). They were generated with the project's installed FFmpeg: four seconds of a 440-Hz sine, stereo MP3 at 44.1 kHz; video uses 48-kHz AAC/Opus, yuv420p and one encoding thread. They were uploaded through the actual library file chooser/admission flow, not inserted into the database.

## Tool distinctions and limits

Native media controls live in browser UI/shadow controls: role locators did not find their Play buttons. The initial MP4 keyboard attempt during loading failed; subsequent inspection confirmed readyState 4 without media errors, and native accessibility/screenshot controls worked. Full playback observations above use actual UI input and read-only media state, not injected `play()` calls. MP4 pause/seek was not conclusively demonstrated; those actions passed on WebM. Physical audible output was not observed, so the presence of a tone track and ended playback do not establish an audible-output Pass.

The first viewport request was followed by a measurement of another tab that remained 1280 pixels; that is not narrow evidence. Applying the override to the active draft tab produced the confirmed 320×800 viewport above. The native summary and pressed appearance buttons expose different accessibility roles in the native tree and DOM; keyboard checks used their observed DOM elements. No production fix or product defect is inferred from those tool-selector differences.

Chrome was initially absent from both connected-browser and native-window inventories; opening it through browser control returned “Browser is not available: chrome.” The user opened Chrome with its extension connected, which unblocked the actual 200% checks above. Native Chrome confirmed **Zoom: 100%** after restoration. No CSS scaling or viewport change was substituted for actual browser zoom. The original Chrome New Tab was preserved; the temporary QA tab was closed.

Chrome and the available in-app browser do not establish an independent cross-engine matrix. Screen-reader interaction, physical audible output, full-size/maximum-duration media compatibility, unavailable-provider variations, and release-wide performance/accessibility checks remain unverified. These belong to explicit remaining acceptance (including the release-wide #26 gate), not repeated admission-format implementation. Protected publication/viewer integration remains #40's responsibility. #13 and whole G5 are not declared Done by this bounded pass.

## Related retained-data result

PR #101's guarded reconciliation was reviewed, merged and applied to the seven previously identified synthetic retained files. All ten protected copies passed the inode/device/digest boundary, with unchanged quota and durable references. The formerly failing draft save/reload now passes; retained text/images open, MP4/WebM metadata loads without errors, and the 611-byte retained PDF downloaded with a matching SHA-256. [#99's recorded acceptance](https://github.com/Farhad-V/Web-Resumefolio/issues/99#issuecomment-7373325907) closes that observed local failure. The exact historical host lifecycle trigger and portable volume identity remain outside that result.

No additional automated suite run was needed for these documentation-only changes. The identified merged candidate passed 209 Core tests / 3,283 assertions, Pint 186 PHP files and PHPStan before merge; its post-merge hosted run also passed. CI for this evidence PR is recorded on the PR itself.
