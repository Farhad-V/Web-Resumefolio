# TECH-0154 source and requirement trace appendix

Candidate: 1da62bc5ddc1018c766c8d615d1ac5a157411490. Read-only source inventory, not runtime acceptance.

## Page components
- `Application/Core/resources/js/pages/YoutubePreview.tsx`
- `Application/Core/resources/js/pages/WorkspaceSection.tsx`
- `Application/Core/resources/js/pages/Workspace.tsx`
- `Application/Core/resources/js/pages/Welcome.tsx`
- `Application/Core/resources/js/pages/TwoFactorSetup.tsx`
- `Application/Core/resources/js/pages/SubmittedMaterials.tsx`
- `Application/Core/resources/js/pages/SubmissionEvent.tsx`
- `Application/Core/resources/js/pages/SubmissionContexts.tsx`
- `Application/Core/resources/js/pages/SharedPublication.tsx`
- `Application/Core/resources/js/pages/ResumeSource.tsx`
- `Application/Core/resources/js/pages/ResumeIndex.tsx`
- `Application/Core/resources/js/pages/ResumeEditor.tsx`
- `Application/Core/resources/js/pages/PublicationShow.tsx`
- `Application/Core/resources/js/pages/PublicationSharing.tsx`
- `Application/Core/resources/js/pages/PublicationReview.tsx`
- `Application/Core/resources/js/pages/PublicationPdfReconciliation.tsx`
- `Application/Core/resources/js/pages/PrivateProfile.tsx`
- `Application/Core/resources/js/pages/PrivateAccount.tsx`
- `Application/Core/resources/js/pages/MediaLibrary.tsx`
- `Application/Core/resources/js/pages/InviteAccount.tsx`
- `Application/Core/resources/js/pages/AuthForm.tsx`
- `Application/Core/resources/js/pages/ApplicationResume.tsx`
- `Application/Core/resources/js/pages/ApplicationProgress.tsx`
- `Application/Core/resources/js/pages/ApplicationIndex.tsx`
- `Application/Core/resources/js/pages/ApplicationDetails.tsx`
- `Application/Core/resources/js/pages/ActivateAccount.tsx`
- `Application/Core/resources/js/pages/AccountAdministration.tsx`
- `Application/ProjectForge/resources/js/pages/WorkspaceAccess.tsx`
- `Application/ProjectForge/resources/js/pages/Workspace.tsx`
- `Application/ProjectForge/resources/js/pages/Welcome.tsx`

## Literal route declarations


### Application/Core/routes/web.php

```text
39: Route::get('/', fn () => Inertia::render('Welcome', ['appName' => config('app.name')]))->name('home');
42:     Route::get('/.well-known/jwks.json', [ActorJwksController::class, 'show'])->middleware('throttle:120,1,actor-jwks');
43:     Route::get('/identity/authorize', [IdentityController::class, 'authorize'])
48:     Route::get('/shared', [PublicationShareController::class, 'gate']);
49:     Route::post('/shared/access', [PublicationShareController::class, 'admit']);
50:     Route::get('/shared/view', [PublicationShareController::class, 'show']);
51:     Route::get('/shared/files/{artifactId}', [PublicationShareController::class, 'file']);
52:     Route::get('/shared/pdfs/{variant}/{artifactId}', [PublicationShareController::class, 'pdf']);
53:     Route::get('/shared/youtube/{linkId}/{kind}', [PublicationShareController::class, 'youtube']);
54:     Route::post('/shared/leave', [PublicationShareController::class, 'leave']);
55:     Route::get('/activate', [ActivateAccountController::class, 'create'])->name('activation.create');
56:     Route::post('/activate', [ActivateAccountController::class, 'store'])->middleware('throttle:10,1')->name('activation.store');
58:         Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
59:         Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware(LoginThrottle::class)->name('login.store');
60:         Route::get('/two-factor-challenge', [SecondFactorController::class, 'challenge'])->name('two-factor.login');
61:         Route::post('/two-factor-challenge', [SecondFactorController::class, 'verify'])->middleware('throttle:two-factor')->name('two-factor.verify');
63:     Route::post('/logout', [EndSessionController::class, 'destroy'])->middleware('throttle:10,1')->name('logout');
64:     Route::get('/forgot-password', fn () => Inertia::render('AuthForm', ['mode' => 'forgot']))->name('password.request');
65:     Route::post('/forgot-password', [PasswordRecoveryController::class, 'request'])->middleware('throttle:recovery')->name('password.email');
66:     Route::get('/reset-password', fn () => Inertia::render('AuthForm', ['mode' => 'reset']))->name('password.reset');
67:     Route::post('/reset-password', [PasswordRecoveryController::class, 'reset'])->middleware('throttle:recovery')->name('password.update');
70:         Route::get('/workspace', [WorkspaceController::class, 'index'])->name('workspace');
71:         Route::get('/workspace/resumes', [ResumeDraftController::class, 'index'])->name('resumes.index');
72:         Route::get('/workspace/media', [MediaLibraryController::class, 'index'])->name('media.index');
73:         Route::post('/media/text', [MediaLibraryController::class, 'store'])->middleware('throttle:20,1');
74:         Route::post('/media/images', [MediaLibraryController::class, 'image'])->middleware('throttle:20,1');
75:         Route::post('/media/pdfs', [MediaLibraryController::class, 'pdf'])->middleware('throttle:20,1');
76:         Route::post('/media/av', [MediaLibraryController::class, 'av'])->middleware('throttle:20,1');
77:         Route::post('/media/youtube', [YoutubeLinkController::class, 'store'])->middleware('throttle:20,1');
78:         Route::get('/media/youtube/{linkId}', [YoutubeLinkController::class, 'show']);
79:         Route::post('/media/youtube/{linkId}/retirement', [YoutubeLinkController::class, 'retire'])->middleware('throttle:20,1');
80:         Route::get('/resumes/{id}/drafts/{locale}/youtube/{linkId}', [YoutubeLinkController::class, 'draft']);
81:         Route::get('/media/{artifactId}', [PrivateMediaController::class, 'show']);
82:         Route::get('/media/{artifactId}/content', [PrivateMediaController::class, 'content']);
83:         Route::get('/media/{artifactId}/retirement', [MediaLibraryController::class, 'retirement'])->middleware('throttle:20,1');
84:         Route::post('/media/{artifactId}/retirement', [MediaLibraryController::class, 'retirement'])->middleware('throttle:20,1');
85:         Route::get('/resumes/{id}/drafts/{locale}/media/{artifactId}/content', [PrivateMediaController::class, 'draftContent']);
86:         Route::post('/resumes', [ResumeDraftController::class, 'store'])->middleware('throttle:20,1');
87:         Route::post('/resumes/{id}/submission-contexts', [SubmittedMaterialController::class, 'store'])->middleware('throttle:20,1');
88:         Route::get('/resumes/{id}/submissions', [SubmittedMaterialController::class, 'index']);
89:         Route::get('/resumes/{id}/submission-contexts/{applicationId}', [SubmittedMaterialController::class, 'show']);
90:         Route::get('/resumes/{id}/submission-contexts/{applicationId}/details', [SubmittedMaterialController::class, 'details']);
91:         Route::patch('/resumes/{id}/submission-contexts/{applicationId}/details', [SubmittedMaterialController::class, 'updateDetails'])->middleware('throttle:20,1');
92:         Route::post('/resumes/{id}/submission-contexts/{applicationId}/preparation', [SubmittedMaterialController::class, 'prepare'])->middleware('throttle:20,1');
93:         Route::post('/resumes/{id}/submission-contexts/{applicationId}/review', [SubmittedMaterialController::class, 'review'])->middleware('throttle:20,1');
94:         Route::post('/resumes/{id}/submission-contexts/{applicationId}/captures', [SubmittedMaterialController::class, 'capture'])->middleware('throttle:10,1');
95:         Route::post('/resumes/{id}/submission-contexts/{applicationId}/captures/{captureId}/reconcile', [SubmittedMaterialController::class, 'reconcile'])->middleware('throttle:10,1');
96:         Route::get('/resumes/{id}/submission-contexts/{applicationId}/events/{eventId}', [SubmittedMaterialController::class, 'event']);
97:         Route::get('/resumes/{id}/submission-contexts/{applicationId}/events/{eventId}/files/{artifactId}', [SubmittedMaterialController::class, 'file']);
98:         Route::post('/resumes/{id}/drafts', [ResumeDraftController::class, 'variant'])->middleware('throttle:20,1');
99:         Route::get('/resumes/{id}/drafts/{locale}', [ResumeDraftController::class, 'show']);
100:         Route::get('/resumes/{id}/drafts/{locale}/publication', [PublicationController::class, 'review']);
101:         Route::post('/resumes/{id}/drafts/{locale}/publications', [PublicationController::class, 'store'])->middleware('throttle:10,1');
102:         Route::get('/resumes/{id}/publications/{publicationId}', [PublicationController::class, 'show']);
103:         Route::post('/resumes/{id}/publications/{publicationId}/withdrawal', [PublicationController::class, 'withdraw'])->middleware('throttle:10,1');
104:         Route::get('/resumes/{id}/publications/{publicationId}/sharing', [PublicationShareController::class, 'index']);
105:         Route::post('/resumes/{id}/publications/{publicationId}/shares', [PublicationShareController::class, 'store'])->middleware('throttle:6,1');
106:         Route::patch('/resumes/{id}/publications/{publicationId}/shares/{shareId}', [PublicationShareController::class, 'update'])->middleware('throttle:10,1');
107:         Route::post('/resumes/{id}/publications/{publicationId}/pdfs', [GeneratedPublicationPdfController::class, 'store'])->middleware('throttle:6,1');
108:         Route::post('/resumes/{id}/publications/{publicationId}/pdfs/{renditionId}/recovery', [GeneratedPublicationPdfController::class, 'recover'])->middleware('throttle:6,1');
109:         Route::get('/resumes/{id}/publications/{publicationId}/pdfs/{renditionId}/reconciliation', [GeneratedPublicationPdfController::class, 'reconciliation'])->middleware('throttle:10,1');
110:         Route::post('/resumes/{id}/publications/{publicationId}/pdfs/{renditionId}/reconciliation', [GeneratedPublicationPdfController::class, 'reconciliation'])->middleware('throttle:6,1');
111:         Route::get('/resumes/{id}/publications/{publicationId}/media/{artifactId}', [PrivateMediaController::class, 'publicationContent']);
112:         Route::post('/resumes/{id}/drafts/{locale}/pdfs', [GeneratedDraftPdfController::class, 'store'])->middleware('throttle:6,1');
113:         Route::put('/resumes/{id}/drafts/{locale}/uploaded-pdf', [UploadedDraftPdfController::class, 'update'])->middleware('throttle:20,1');
114:         Route::put('/resumes/{id}/drafts/{locale}/pdf-downloads', [PdfDownloadSettingsController::class, 'update'])->middleware('throttle:20,1');
115:         Route::get('/resumes/{id}/drafts/{locale}/pdf-downloads/{variant}/{artifactId}', [PrivateMediaController::class, 'pdfContent']);
116:         Route::patch('/resumes/{id}/drafts/{locale}', [ResumeDraftController::class, 'update']);
117:         Route::get('/resumes/{id}/drafts/{locale}/source', [ResumeDraftController::class, 'preview']);
118:         Route::post('/resumes/{id}/drafts/{locale}/apply', [ResumeDraftController::class, 'apply']);
119:         Route::get('/workspace/applications', [ApplicationController::class, 'index']);
120:         Route::post('/applications', [ApplicationController::class, 'store'])->middleware('throttle:20,1');
121:         Route::get('/applications/{applicationId}', [ApplicationController::class, 'show']);
122:         Route::get('/applications/{applicationId}/details', [ApplicationController::class, 'details']);
123:         Route::patch('/applications/{applicationId}/details', [SubmittedMaterialController::class, 'updateCanonicalDetails'])->middleware('throttle:20,1');
124:         Route::get('/applications/{applicationId}/progress', [ApplicationController::class, 'progress']);
125:         Route::post('/applications/{applicationId}/progress', [ApplicationController::class, 'recordProgress'])->middleware('throttle:20,1');
126:         Route::get('/applications/{applicationId}/resume', [ApplicationController::class, 'resume']);
127:         Route::patch('/applications/{applicationId}/resume', [ApplicationController::class, 'changeResume'])->middleware('throttle:20,1');
128:         Route::get('/workspace/{section}', [WorkspaceController::class, 'section'])->whereIn('section', ['projectforge'])->name('workspace.section');
129:         Route::get('/account', [PrivateAccountController::class, 'show'])->name('account.show');
130:         Route::get('/account/storage-reservations', [StorageReservationController::class, 'index']);
131:         Route::post('/account/storage-reservations', [StorageReservationController::class, 'store'])->middleware('throttle:20,1');
132:         Route::put('/account/storage-reservations/{id}/content', [StorageReservationController::class, 'content'])->middleware('throttle:20,1');
133:         Route::delete('/account/storage-reservations/{id}', [StorageReservationController::class, 'destroy'])->middleware('throttle:20,1');
134:         Route::get('/account/storage-reservations/{id}/reconciliation', [StorageReservationController::class, 'reconciliation']);
135:         Route::post('/account/storage-reservations/{id}/reconciliation', [StorageReservationController::class, 'reconciliation'])->middleware('throttle:6,1');
136:         Route::get('/accounts/{userId}', [PrivateAccountController::class, 'show'])->name('account.private');
137:         Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
138:         Route::get('/profiles/{profileId}', [ProfileController::class, 'show'])->name('profile.private');
139:         Route::patch('/profiles/{profileId}', [ProfileController::class, 'update'])->name('profile.update');
140:         Route::get('/user/confirm-password', fn () => Inertia::render('AuthForm', ['mode' => 'confirm']))->name('password.confirm');
141:         Route::post('/user/confirm-password', [ConfirmPasswordController::class, 'store'])->middleware('throttle:6,1')->name('password.confirm.store');
143:             Route::delete('/account/sessions', [PrivateAccountController::class, 'revoke'])->name('sessions.revoke-all');
144:             Route::post('/account/sessions/{digest}/revoke', [PrivateAccountController::class, 'revoke'])->name('sessions.revoke');
145:             Route::get('/security/two-factor', [SecondFactorController::class, 'setup'])->name('two-factor.setup');
146:             Route::post('/user/two-factor-authentication', [SecondFactorController::class, 'enable'])->middleware('throttle:6,1')->name('two-factor.enable');
147:             Route::post('/user/confirmed-two-factor-authentication', [SecondFactorController::class, 'confirm'])->middleware('throttle:two-factor')->name('two-factor.confirm');
148:             Route::post('/user/two-factor-recovery-codes', [SecondFactorController::class, 'regenerate'])->middleware('throttle:6,1')->name('two-factor.recovery-codes');
149:             Route::delete('/user/two-factor-authentication', [SecondFactorController::class, 'disable'])->name('two-factor.disable');
153:         Route::get('/admin/invitations', [AccountInvitationController::class, 'create'])->name('invitations.create');
154:         Route::post('/admin/invitations', [AccountInvitationController::class, 'store'])->middleware('throttle:10,1')->name('invitations.store');
157:         Route::get('/admin/accounts', [AccountAdministrationController::class, 'index'])->name('accounts.manage');
158:         Route::post('/admin/accounts/{userId}/{operation}', [AccountAdministrationController::class, 'change'])->whereIn('operation', ['state', 'administrator', 'revoke_sessions'])->name('accounts.change');
```

### Application/ProjectForge/routes/web.php

```text
9: Route::get('/', fn () => Inertia::render('Welcome', ['appName' => config('app.name'), 'identityEnabled' => (bool) config('identity.enabled')]))->name('home');
13:         Route::post('/workspace/repositories', [RepositoryCreateController::class, 'store'])->middleware('throttle:20,1,forge-repository-create');
14:         Route::get('/workspace/repositories/{repository}/provisioning', [RepositoryCreateController::class, 'show'])->middleware('throttle:60,1,forge-repository-status');
16:     Route::get('/workspace', [IdentityController::class, 'workspace'])->middleware('throttle:60,1,forge-workspace')->name('workspace');
18:         Route::post('/identity/git-credentials', [GitAuthorityController::class, 'store'])->middleware('throttle:10,1,git-credential-issue');
19:         Route::delete('/identity/git-credentials/{credential}', [GitAuthorityController::class, 'destroy'])->middleware('throttle:20,1,git-credential-revoke');
21:     Route::get('/identity/start', [IdentityController::class, 'start'])->middleware('throttle:20,1,forge-start');
22:     Route::get('/identity/callback', [IdentityController::class, 'callback'])->middleware('throttle:20,1,forge-callback');
23:     Route::get('/identity/session', [IdentityController::class, 'session'])->middleware('throttle:60,1,forge-session');
24:     Route::post('/identity/logout', [IdentityController::class, 'logout'])->middleware('throttle:20,1,forge-logout');
```

### Application/ProjectForge/routes/api.php

```text
14:     Route::patch('/v1/repositories/{repository}/issues/{issue}', [IssueUpdateController::class, 'update'])->middleware('throttle:60,1,forge-issue-write');
15:     Route::post('/v1/repositories/{repository}/issues', [IssueCreateController::class, 'store'])->middleware('throttle:60,1,forge-issue-write');
16:     Route::get('/v1/repositories/{repository}/issues', [IssueApiController::class, 'index'])->middleware('throttle:60,1,forge-issue-read');
17:     Route::get('/v1/repositories', [RepositoryApiController::class, 'index'])->middleware('throttle:60,1,forge-repository-read');
18:     Route::get('/v1/repositories/{repository}/files', [RepositoryApiController::class, 'files'])->middleware('throttle:60,1,forge-repository-read');
19:     Route::get('/v1/repositories/{repository}/history', [RepositoryApiController::class, 'history'])->middleware('throttle:60,1,forge-repository-read');
22:             Route::post('/git/broker/admit', [GitBrokerController::class, 'admit'])->middleware('throttle:120,1,git-broker');
23:             Route::post('/git/broker/finish', [GitBrokerController::class, 'finish'])->middleware('throttle:120,1,git-broker');
25:         Route::post('/git/storage', [GitStorageController::class, 'handle'])->middleware('throttle:120,1,git-storage');
26:         Route::post('/git/authorize', [GitAuthorityController::class, 'authorize'])->middleware('throttle:120,1,git-authority');
28:     Route::get('/identity', [IdentityController::class, 'api'])->middleware('throttle:60,1,forge-api');
```

## Exact existing criterion records referenced by the journey matrix

Source: Docs/SDLC/02-Requirements-Engineering/03-Requirements-Traceability-Matrix/02-Criterion-Coverage.md. Original relative links below resolve against that source document. References denote scope, not whole-criterion acceptance.

| Criterion | Scope | Observable check | Design reference | Mapping state | Product test |
| --- | --- | --- | --- | --- | --- |
| ACC-D01-AC01 | Selected MVP slice | Given two distinct test accounts, when each performs a permitted own-account operation, the operation is attributed to the corresponding account context. | [Design clause](../../04-System-Design/03-Low-Level-Design/03-Detailed-Module-Design.md#design-record-03-component-and-module-design-components-identity-and-access-md--heading-establishcontext--endsession--endallsessions) | Runtime evidence scoped to #10; broader resource checks retained | [Pass — Core scope](../../05-Agile-Iterative-Development/Sprints/Sprint-03/Evidence/I10-T04.md) |
| PRP-D01-AC01 | Selected MVP | Representative valid records retain the intended user/content context and agreed information. | [Design clause](../../04-System-Design/03-Low-Level-Design/03-Detailed-Module-Design.md#design-record-03-component-and-module-design-components-professional-presentation-md--heading-saveprofile--saveevidenceassociation) | Design provision mapped; runtime unverified | Not executed |
| PDF-D01-AC01 | Selected MVP | Representative generated output corresponds to the intended resume and defined revision, not an unrelated or silently stale source. | [Design clause](../../04-System-Design/03-Low-Level-Design/03-Detailed-Module-Design.md#design-record-03-component-and-module-design-components-representation-and-sharing-md--heading-associateuploadedpdf--requestgeneratedrendition) | Design provision mapped; runtime unverified | Not executed |
| APP-D01-AC01 | Selected MVP | A valid application identifies the intended company/position without silently substituting another opportunity. | [Design clause](../../04-System-Design/03-Low-Level-Design/03-Detailed-Module-Design.md#design-record-03-component-and-module-design-components-applications-md--heading-savepreparationcontext-applicationid-expectedversion-preparationinput) | Design provision mapped; runtime unverified | Not executed |
| GIT-D01-AC01 | Selected MVP | A valid authorized creation produces an identifiable hosted repository usable by the agreed Git interface, not merely an external link. | [Design clause](../../04-System-Design/03-Low-Level-Design/03-Detailed-Module-Design.md#design-record-03-component-and-module-design-components-git-collaboration-md--heading-createrepository--browserepository) | Design provision mapped; runtime unverified | Not executed |
| PKS-D01-AC01 | Selected MVP slice | A valid project/board is identifiable in its intended authorized work context. | [Design clause](../../04-System-Design/03-Low-Level-Design/05-API-Specification.md#mvp-json-schemas) | Design provision mapped; runtime unverified | Not executed |
| EIF-D02-AC01 | Selected MVP slice | Representative agreed workflows identify the relevant resource/account and available operation without implying unauthorized capability. | [Design clause](../../04-System-Design/02-UI-UX-Design/08-Screen-Specifications.md#4-forms-feedback-and-recovery) | Design provision mapped; runtime unverified | Not executed |
| MVP-AC01 | Supplemental MVP | User saves application status, next action and timezone-defined follow-up date without a mail/calendar connection; other users and employer viewers cannot retrieve it | [Design clause](../../04-System-Design/03-Low-Level-Design/04-Database-Design.md#mvp-application-columns) | Design provision mapped; runtime unverified | Not executed |
| MVP-AC02 | Supplemental MVP | User uploads each supported media category privately, selects it for one resume and publishes explicitly; another resume/link cannot retrieve it through preview/direct/range URLs | [Design clause](../../04-System-Design/03-Low-Level-Design/03-Detailed-Module-Design.md#design-record-03-component-and-module-design-components-representation-and-sharing-md--heading-mvp-private-media-flow) | Design provision mapped; runtime unverified | Not executed |
| MVP-AC03 | Supplemental MVP | ProjectForge SSO binds pinned issuer + immutable Core UUID, rejects bad state/PKCE/redirect, and requires explicit active entitlement; disable stops the next new browser/API/Git request | [Design clause](../../04-System-Design/03-Low-Level-Design/05-API-Specification.md#independent-sessions-and-oauth-admission) | Design provision mapped; runtime unverified | Not executed |
| MVP-AC04 | Supplemental MVP | Real clients clone/fetch/pull/push through authorized Smart HTTP; expired/revoked/wrong-repo PAT, anonymous/dumb HTTP, traversal/header/environment/hook bypasses and quota races fail safely | [Design clause](../../04-System-Design/03-Low-Level-Design/03-Detailed-Module-Design.md#design-record-03-component-and-module-design-components-git-collaboration-md--heading-transfergitcontext-repositoryid-transportoperation-refintent) | Design provision mapped; runtime unverified | Not executed |
| MVP-AC05 | Supplemental MVP | A 10-page English/German PDF preserves accents/fonts/page flow within T06/T09 bounds; uploaded/generated modes and missing language remain explicit | [Design clause](../../04-System-Design/03-Low-Level-Design/03-Detailed-Module-Design.md#design-record-03-component-and-module-design-components-representation-and-sharing-md--heading-associateuploadedpdf--requestgeneratedrendition) | Design provision mapped; runtime unverified | Not executed |
| MVP-AC06 | Supplemental MVP | Publication or submitted-set crash/retry never loses a referenced artifact, silently changes actual submitted bytes or reports success before durable capture | [Design clause](../../04-System-Design/03-Low-Level-Design/04-Database-Design.md#mvp-protected-foreign-keys) | Design provision mapped; runtime unverified | Not executed |
| MVP-AC07 | Supplemental MVP | Concurrent upload/Git writes honor effective per-file/user/global reservations and free-space thresholds including temporary bytes; denial retains consistent existing data | [Design clause](../../04-System-Design/03-Low-Level-Design/04-Database-Design.md#concrete-write-locks-and-reference-protection) | Design provision mapped; runtime unverified | Not executed |
| MVP-AC09 | Supplemental MVP | Admin provisions accounts/policies without acquiring user-private content; invited user completes login/recovery and Admin TOTP; public signup and cross-user ID changes fail | [Design clause](../../04-System-Design/03-Low-Level-Design/04-Database-Design.md#core-identity-and-presentation) | Runtime evidence scoped to #10; broader resource checks retained | [Pass — Core scope](../../05-Agile-Iterative-Development/Sprints/Sprint-03/Evidence/I10-T04.md) |
| MVP-AC10 | Supplemental MVP | Fixed ProjectForge Kanban moves preserve issue identity, authorized assignee, Low/Normal/High priority and optional due date; board access never confers repository write | [Design clause](../../04-System-Design/03-Low-Level-Design/05-API-Specification.md#mvp-json-schemas) | Design provision mapped; runtime unverified | Not executed |