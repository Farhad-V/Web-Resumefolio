# I13-T01e — Private YouTube links

## Contract and scope

My Files accepts an explicitly named, optionally EN/DE/neutral external video link. Saving never fetches a remote page, thumbnail, oEmbed response or player and never creates an upload reservation. The URL is not proof of availability, permission or ownership of the external video. Publication/employer delivery remains outside this owner-workspace slice.

`POST /media/youtube` accepts only `url`, `name` and `locale`. URL parsing permits HTTPS on exact `youtube.com`, `www.youtube.com`, `m.youtube.com` or `youtu.be` hosts. Supported paths are `/watch?v=ID`, `/shorts/ID`, `/embed/ID` and the short-host `/ID`; IDs contain exactly 11 ASCII letters/digits/underscore/hyphen. Credentials, explicit ports, fragments, percent/backslash/non-ASCII input, duplicate parameters, playlists, redirects and arbitrary player options are rejected. Only `v`, `si`, `feature`, `t` and `start` query keys with bounded safe values are recognized. Sharing/start parameters are discarded. No submitted iframe HTML or embed destination is accepted.

Only the extracted video ID is stored. Read models derive canonical `https://www.youtube.com/watch?v=ID` and `https://www.youtube-nocookie.com/embed/ID?autoplay=0&rel=0` URLs. Saved labels are escaped by React; there is no raw HTML rendering. An owner has up to 100 distinct saved video identities, including retired ones. Identical repeated saves return the same identity; changed details or a retired identity return a conflict. Labels/language are immutable in this slice. Removal does not delete a video from YouTube or make the saved identity reusable.

## Authority, state and reference safety

All routes require current Core authentication and applicable administrator second factor, plus ordinary web CSRF protection for mutations. Services revalidate the session under a fresh owning-user row lock. Read/retire queries include the owner and do not grant administrators access to another user's links. Private response cache/history behavior is inherited from the workspace.

`youtube_links` has owner/video uniqueness, an immutable UUID, bounded version and `saved`/`retired` states. `resume_youtube_links` records ordered IDs against the actual language draft. Composite foreign keys enforce both draft-owner and link-owner consistency. No existing artifact or storage reservation is fabricated for an external link.

Draft saves lock actor → resume → draft → links, validate current draft version, owned active links and matching/neutral locale, then atomically replace associations with the content/version update. Files and YouTube links share the existing maximum of 20 selections. Omitted selection fields preserve existing selections for older clients and profile-source application. Each language draft is independent. Concurrent removal uses the same actor lock and checks actual associations; either removal wins and selection fails, or selection wins and removal is denied. Retired IDs cannot be previewed, reselected or restored by replaying a stale save.

Owner preview: `GET /media/youtube/{linkId}`. Saved-draft preview: `GET /resumes/{id}/drafts/{locale}/youtube/{linkId}` additionally requires the exact persisted association. These routes serve private metadata and local UI, not proxied provider bytes. External-host access and availability remain controlled by YouTube; revoking Core access does not revoke a publicly known external URL.

## Browser boundary

Preview initially has no iframe or third-party thumbnail/script. An explicit **Load YouTube player** action mounts the fixed privacy-enhanced iframe after a visible external-service notice. **Unload player** removes it. Changing link/page resets local load consent. The frame is cross-origin and sandboxed with only scripts, its own origin and presentation; no parent navigation, forms or popups are granted. Autoplay and the iframe JS API are not enabled.

`referrerPolicy="strict-origin"` on the iframe intentionally sends only the Core origin, overriding the document's default no-referrer behavior for this request. YouTube requires an HTTP Referer for embedded playback; private resource IDs, labels and page paths are not sent in it. Loading still exposes the viewer's network address and provider interaction; privacy-enhanced mode is not anonymity. A canonical external watch link is always available when playback is restricted or unavailable. Full provider playback/availability is separate from local link validation.

References: [official player parameters](https://developers.google.com/youtube/player_parameters), [privacy-enhanced mode and required Referer](https://support.google.com/youtube/answer/171780).
