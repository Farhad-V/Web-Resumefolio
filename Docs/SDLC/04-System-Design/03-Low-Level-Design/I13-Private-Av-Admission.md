# I13-T01d — Private audio/video admission

## Selected contract

Owner-authenticated `POST /media/av` accepts the existing reservation/version/name/locale shape. The reservation must be finalized, current, owned and within both the current persisted policy and the configured ceiling. Uploading never publishes or selects a file.

| Container | Tracks | Ceiling | Additional profile |
| --- | --- | --- | --- |
| MP3 | Exactly one MP3 audio track | 50 MiB | Mono/stereo, 8–48 kHz, up to 30 minutes |
| MP4 | Exactly one H.264 video track; optional AAC audio | 250 MiB | 8-bit yuv420p; width ≤1920, height ≤1080, average rate ≤30 fps; up to 10 minutes |
| WebM | Exactly one VP8/VP9 video track; optional Opus/Vorbis audio | 250 MiB | Same video bounds; mono/stereo 8–48 kHz audio |

Magic/container identity, extension and category must agree. WebM requires an actual EBML `DocType=webm`, not just a Matroska signature. MP4 accepts selected `ftyp` major brands. Subtitles, extra tracks, attached pictures, attachments and unsupported codecs are rejected. Original bytes and metadata remain unchanged. This is a bounded compatibility profile, not a sanitization or malware guarantee. Complex inputs can exceed processing allowances even when size/duration are within ceilings.

## Durable boundary and authority

`beginAv` uses the existing global → actor → account → reservation locking order. It reads the held canonical inode, computes the digest incrementally, stages a quarantined artifact, creates a hashed worker receipt and protects/charges the original reservation in one transaction. This commits before native validation.

`PrivateAv` holds the single nonblocking audio/video processor flock through staging, probing, decoding and completion. The native process receives the already opened inode as FD 0; `/proc/self/fd/0` provides seeking without a caller-controlled pathname. `finishAv` revalidates the current session, receipt, state and canonical bytes before making the artifact usable. Failure clears the receipt and leaves private bytes charged until explicit retirement. A retry of an identical completed input is idempotent; uncertain, failed, retired or changed attempts cannot restart or restore themselves.

Retirement takes image → PDF → audio/video slots → receiving barrier → SQL locks. It cannot race a live parser. A killed parent releases its flock; retirement fences the abandoned receipt durably before unlink/refund. Draft selection and actual association/reference checks continue to prevent retirement of selected files.

## Native validation limits

The runtime installs Debian FFmpeg/ffprobe. Executables are fixed server configuration, never request inputs. Shell-free argument arrays force only `mp3`, `mov` or `matroska` demuxers and the `file` input protocol. MP4 external data references and absolute paths are disabled. Playlist/network protocols are not admitted. Processes receive a minimal environment, cwd `/`, one decoder thread, a 64-MiB individual-allocation ceiling, 1-GiB address-space ceiling, 45 CPU seconds, no output-file bytes/core dump, 32 descriptors and a parent-enforced 60-second deadline per process. Captured stdout is capped at 256 KiB and stderr at 8 KiB. Every process is killed/reaped on failure; errors are not returned verbatim.

ffprobe checks stream/container metadata. FFmpeg then decodes all admitted tracks to a null muxer, with strict error handling and no persisted output. The final progress duration is independently bounded; zero/incomplete output fails. No transcoding service or background queue is introduced. These controls are resource bounds, not a complete native-code sandbox.

## Protected streaming delivery

Audio/video retrieval verifies owner/session authority and the entire protected inode's length/digest incrementally before emitting headers/body. The response owns the held handle and emits full or single-range content in ≤64-KiB chunks, closing the handle afterward. HEAD/416 close it without a body. Existing ETag, range, download, private cache and substituted-ID behavior remain in force. Draft selection uses the same incremental verification rather than loading large video bodies into PHP memory.

For admitted audio/video only, CSP is `default-src 'none'; media-src 'self'; sandbox allow-same-origin`. Browser-native media documents need their own same-origin media source; the prior opaque-origin sandbox and default denial prevented playback. Scripts, frames and other resources stay denied. Text/images/PDF retain their prior policy, including PDF attachment-only delivery.

## References and exclusions

- [FFprobe documentation](https://ffmpeg.org/ffprobe.html)
- [FFmpeg protocol whitelist](https://ffmpeg.org/ffmpeg-protocols.html)
- [FFmpeg demuxers and MP4 data-reference options](https://ffmpeg.org/ffmpeg-formats.html)
- [WebM container guidelines](https://www.webmproject.org/docs/container/)
- [CSP media sources](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Content-Security-Policy/media-src) and [sandbox origin behavior](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Content-Security-Policy/sandbox)

Safe YouTube embeds, publication/employer/viewer workflows, generated/uploaded-resume PDF modes and full G5 compatibility remain outside this slice. No package-level acceptance is implied.
