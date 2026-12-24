# Listening practice (mod_whakaharatau)

*Whakaharatau* is te reo Māori for "practise, rehearse".

A Moodle activity for listening practice with pictures. Each slide shows an image and a set of
audio clips. The learner plays the clips and chooses the one that matches the picture; the
server marks the answer. Teachers build an activity by uploading images and audio files (one at
a time, or in bulk as a ZIP), and choose:

- **Practice** (default, ungraded) or **Test** (graded) mode,
- shuffle on or off, and repeat off, all, or missed slides only (Practice),
- fixed or random option order, tries per slide, feedback after each answer or only at the end,
- scoring by correct answers or by slides completed, attempts allowed and grading method (Test),
- the picture's size (fitted to the picture, or a set width) and a fade of its edge, for each slide and the cover,
- a progress bar, autoplay of a slide's prompt audio, transcripts before answering,
- whether the activity runs inline on the course page as well as on its own page.

Site administrators set the defaults (with "Advanced" and "Locked" flags) under
*Site administration > Plugins > Activity modules > Listening practice*.

Recordings are MP3, M4A, OGG or WAV. Files are checked by content: a video or a photo is refused whatever its name.

### Changing the settings while learners are working

Mode, shuffle and repeat are fixed for an attempt when it starts. Tries, feedback, scoring and review follow the
current settings, so correcting a wrong setting also applies to attempts in progress. A finished attempt keeps its score.

### Reports

- **Report**: attempts, learners, answers, questions and versions. Every heading sorts, results can be filtered by
  learner, cohort and dates, and every table can be downloaded.
- **Versions**: editing a question that has been answered starts a new version of it, and the report compares each
  version with the one before. The change is shown only when enough learners answered both (site setting
  *Smallest result to compare versions*, 5 by default); with fewer it says "Too few to compare".
- **Anonymised report**: question results without learners, with small results hidden (site setting *Smallest
  anonymised result*).
- **Listening practice results**: Test results across the activities of a course, a category or the site, with
  progress and before-and-after comparison.

## Requirements

Moodle 5.2 or 5.3.

## Installation

Copy this folder to `mod/whakaharatau` in your Moodle code (under `public/` on Moodle 5.1 and
later), then visit *Site administration > Notifications* to finish the installation.

## Licence

GNU GPL v3 or later; see `LICENSE`.

The icons in `pix/` are © Adam Jenkins and are distributed under the same licence,
GNU GPL v3 or later.

© 2026 Adam Jenkins <adam@wisecat.net>
