/**
 * Web-Resumefolio
 * Issue: TECH-0156 / #156
 * Resume Builder Prototype
 *
 * Synthetic data only.
 * No backend calls or real persistence.
 */

"use strict";

const ResumeFixtures = {
    templates: [
        { id: "formal", name: "Formal" },
        { id: "two-column", name: "Two-column" },
        { id: "portfolio", name: "Portfolio" }
    ],

    sectionKinds: [
        { id: "summary", name: "Professional summary" },
        { id: "experience", name: "Work experience" },
        { id: "education", name: "Education" },
        { id: "skills", name: "Technical skills" },
        { id: "projects", name: "Projects" },
        { id: "languages", name: "Languages" },
        { id: "certificates", name: "Certificates" },
        { id: "custom", name: "Custom section" }
    ],

    draft: {
        resumeId: "demo-resume-001",
        title: "Software Developer",
        locale: "en",
        version: 1,

        entries: [
            {
                id: "demo-entry-001",
                text: "Software developer focused on maintainable web applications and REST APIs."
            },
            {
                id: "demo-entry-002",
                text: "Developed and maintained web applications at Example Company."
            },
            {
                id: "demo-entry-003",
                text: "Bachelor of Software Engineering, Example University."
            },
            {
                id: "demo-entry-004",
                text: "PHP, Laravel, React, TypeScript, MySQL, Docker and Git."
            }
        ],

        selectedArtifactIds: [],
        selectedYoutubeIds: [],

        presentation: {
            template: "formal",

            sections: [
                {
                    entryId: "demo-entry-001",
                    heading: "Professional Summary",
                    kind: "summary",
                    artifactIds: [],
                    youtubeIds: []
                },
                {
                    entryId: "demo-entry-002",
                    heading: "Work Experience",
                    kind: "experience",
                    artifactIds: [],
                    youtubeIds: []
                },
                {
                    entryId: "demo-entry-003",
                    heading: "Education",
                    kind: "education",
                    artifactIds: [],
                    youtubeIds: []
                },
                {
                    entryId: "demo-entry-004",
                    heading: "Technical Skills",
                    kind: "skills",
                    artifactIds: [],
                    youtubeIds: []
                }
            ]
        }
    },

    media: [],
    youtubeLinks: [],
    renditions: [],

    limits: {
        maxEntries: 100,
        maxHeadingLength: 120,
        maxContentLength: 2000,
        maxSelectedMedia: 20
    }
};
