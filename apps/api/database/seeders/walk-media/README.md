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
