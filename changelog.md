# Changelog

All notable changes to this plugin are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).

## [0.1.0] - 2026-12-24

First release. "Fixed" lists the problems of the development version numbered 2026120200 and earlier.

### Added

- Listening practice activity: slides with a picture and two to six audio clips, marked on the server, as ungraded
  Practice (Repeat All or Missed only) or as a graded Test (tries, attempts, grading method, review).
- Slide editing, bulk import from a ZIP or separate files (by file name or `slides.csv`), and export.
- The player on its own page or on the course page, usable with the keyboard only, with transcripts for deaf and
  hard-of-hearing learners.
- Backup and restore, course reset, privacy export and deletion, a completion rule and events.
- Picture fade settings for each slide and the cover, with site defaults. Requested by @rk-rawiri (#1).
- Question versions, reports by attempt, learner, answer, question and version with sorting, filters and downloads,
  anonymised reports, and reports across activities. Requested by @rk-rawiri (#2).
- Picture size: fitted to the picture, or a set width; and full-width text when there is no picture. Requested by
  @rk-rawiri (#4).
- Short results in te reo Māori under the clips ("Āe, tika ka pai", "Kāo, tēnā anō"), in the words @rk-rawiri gave (#4).
- Site setting "Smallest result to compare versions" (`comparemin`, 5 by default).
- `composer.json` for Packagist, and the camp listing and release workflow.

### Changed

- The Versions report says "Too few to compare" in place of a change when either version was answered by fewer
  learners than the new site setting. A design question discussed with @rk-rawiri (#4).
- The Versions report keeps the players of each version's clips in a closed "Show clips" section (#4).
- The player's web services name a clip by `clip`, a name that holds for one attempt, in place of `optionid`;
  `correctoptionid` is now `correctclip`. A player page left open during the upgrade must be reloaded.

### Fixed

- Restoring a backup could add one learner's answers to another learner's attempt, when the backup held an attempt
  whose user could not be restored. Such an attempt is now left out together with its answers.
- The numbers of the clips, and the times of their files (in the addresses and when a clip is fetched), were sent to
  learners, and could tell the order the teacher entered them in. Learners now get clips only through their own attempt, by names that say
  nothing about the order; transcripts sent after an answer are in the learner's order.
- MP4 videos and iPhone (HEIC) photos were accepted as recordings and would not play. Only files with sound and no
  video are accepted now, including phone recordings saved in a general MP4 format.
- Pictures line up with the corners of the card, and text stays off the picture. Reported by @rk-rawiri (#3).
- The player on the course page was squashed into a narrow strip in course formats such as Tiles. Reported by
  @rk-rawiri (#4).
