# Walk videos (PL-6.3)

Three small real videos for the PL-6.3 walk (`Pl63WalkSeeder`). Nothing is copied from anywhere and nothing shows a person.

| file              | container         | what it is                                                          |
| ----------------- | ----------------- | ------------------------------------------------------------------- |
| `pl63-clip-a.mp4` | MP4 (H.264 + AAC) | 2 s, 320x568, ffmpeg `testsrc2` test picture and a 440 Hz sine tone |
| `pl63-clip-b.mp4` | MP4 (H.264 + AAC) | 2 s, 320x568, ffmpeg `mandelbrot` picture and a 330 Hz sine tone    |
| `pl63-clip-c.mov` | QuickTime (H.264) | 2 s, 320x568, ffmpeg `life` (cellular automaton) picture, no sound  |

Made with ffmpeg 6.1 inside a throwaway container (`jrottenberg/ffmpeg:6.1-alpine`), for example:

    ffmpeg -f lavfi -i "testsrc2=size=320x568:rate=24:duration=2" -f lavfi -i "sine=frequency=440:duration=2" \
      -c:v libx264 -preset veryfast -crf 34 -pix_fmt yuv420p -c:a aac -b:a 48k -shortest -movflags +faststart pl63-clip-a.mp4

A walk that wants to try a bigger file (the 2 GB limit, a slow connection) uses its own file; these stay small on purpose.

Checked afterwards by reading the file boxes (no ffprobe on the machine): all three are 2.0 s, 320x568, H.264 (`avc1`, written by libx264 through ffmpeg 6.1); the two MP4 files also carry an AAC track (`mp4a`); the MOV has the `qt` brand and no audio track.

## Final ads (PL-7.2)

Two more, for the PL-7.2 walk (`Pl72WalkSeeder`): one file that matches the walk wave's editing spec (9:16, 15 to 30 seconds) and one
that does not, so the information-only spec line shows both answers.

| file                       | container         | what it is                                                                    |
| -------------------------- | ----------------- | ----------------------------------------------------------------------------- |
| `pl72-ad-portrait-18s.mp4` | MP4 (H.264 + AAC) | 18 s, 180x320 (9:16), ffmpeg `testsrc2` at 8 fps and a 520 Hz sine tone       |
| `pl72-ad-landscape-8s.mp4` | MP4 (H.264)       | 8 s, 320x180 (16:9), ffmpeg `mandelbrot` at 8 fps, no sound: outside the spec |

Made on 2026-12-08 with the same image (`jrottenberg/ffmpeg:6.1-alpine`, run with no network), for example:

    ffmpeg -f lavfi -i "testsrc2=size=180x320:rate=8:duration=18" -f lavfi -i "sine=frequency=520:duration=18" \
      -c:v libx264 -preset veryfast -crf 38 -pix_fmt yuv420p -c:a aac -b:a 24k -shortest -movflags +faststart pl72-ad-portrait-18s.mp4

Checked with that image's ffprobe: 180x320 and 18.0 s; 320x180 and 8.0 s.

## Second versions (PL-7.3)

One more, for the PL-7.3 walk (`Pl73WalkSeeder`): every V2 uses it, so a reviewer sees at once that the new version is a different
file (other picture, other tone).

| file                          | container         | what it is                                                            |
| ----------------------------- | ----------------- | --------------------------------------------------------------------- |
| `pl73-ad-portrait-v2-20s.mp4` | MP4 (H.264 + AAC) | 20 s, 180x320 (9:16), ffmpeg `smptehdbars` at 8 fps and a 660 Hz tone |

Made on 2026-12-09 with the same image (`jrottenberg/ffmpeg:6.1-alpine`, run with no network):

    ffmpeg -f lavfi -i "smptehdbars=size=180x320:rate=8:duration=20" -f lavfi -i "sine=frequency=660:duration=20" \
      -c:v libx264 -preset veryfast -crf 38 -pix_fmt yuv420p -c:a aac -b:a 24k -shortest -movflags +faststart pl73-ad-portrait-v2-20s.mp4

Checked with that image's ffprobe: H.264 180x320 and AAC, 20.0 s.

## An invented brief (PL-9.1)

| file                     | what it is                                                                                                    |
| ------------------------ | ------------------------------------------------------------------------------------------------------------- |
| `pl91-oatvane-brief.pdf` | A short brief of the invented brand "Oatvane", for the PDF picker of the AI drafts. No real person or company |

Made on 2026-12-14 by a small script on the developer's Mac, with invented text only.
