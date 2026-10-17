"""Vidéo Siraj — étape 3 : montage (ffmpeg) + musique synthétique. Sortie : out/siraj-reel-ar.mp4 (1080x1920, 30 i/s).
Usage : python3 -I kit/video/build.py   (après record.js, assets.py, captions.js, introoutro.js)"""
import json, os, subprocess, sys, math, wave
import numpy as np
HERE = os.path.dirname(os.path.abspath(__file__)); OUT = os.path.join(HERE, 'out'); SC = os.path.join(OUT, 'scenes'); AS = os.path.join(OUT, 'assets'); CP = os.path.join(OUT, 'caps'); BD = os.path.join(OUT, 'build'); os.makedirs(BD, exist_ok=True)
FPS = 30; T = 0.28
# (scène, durée à l'écran, légende)
PLAN = [('00-intro', 3.5, None), ('01-accueil', 3.4, '01'), ('02-calendrier', 3.2, '02'), ('03-appel', 3.6, '03'), ('04-eleve', 3.2, '04'), ('05-invitation', 3.2, '05'), ('06-paiement', 3.8, '06'), ('07-recu', 3.0, '07'),
        ('08-journal', 4.0, '08'), ('09-sante', 4.2, '09'), ('10-derogation', 3.4, '10'), ('11-parent', 3.8, '11'), ('12-prof', 3.2, '12'), ('13-langues', 3.6, '13'), ('99-outro', 6.0, None)]
TRANS = ['slideleft', 'smoothup', 'circleopen', 'slideleft', 'zoomin', 'smoothleft', 'slideup']
def run(cmd): subprocess.run(cmd, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.PIPE)
def render(name, slot, cap):
    m = json.load(open(os.path.join(SC, name + '.json'))); body = m['dur'] if not m.get('full') else m['dur']; f = max(1.0, min(2.2, body / slot)) if not m.get('full') else 1.0
    out = os.path.join(BD, name + '.mp4'); src = os.path.join(SC, name + '.webm'); take = min(body + 0.3, slot * f + 0.2) if not m.get('full') else slot + 0.3
    inp = ['-loop', '1', '-framerate', str(FPS), '-t', str(slot), '-i', os.path.join(AS, 'bg.png'), '-ss', str(m['trim']), '-t', str(take), '-i', src]
    if m.get('full'):
        fc = f"[1:v]fps={FPS},trim=duration={slot},setpts=PTS-STARTPTS,scale=1080:1920,format=yuv420p[v]"; inp = ['-ss', str(m['trim']), '-t', str(take), '-i', src]
        fc = f"[0:v]fps={FPS},trim=duration={slot},setpts=PTS-STARTPTS,scale=1080:1920,format=yuv420p[v]"
    else:
        inp += ['-loop', '1', '-framerate', str(FPS), '-t', str(slot), '-i', os.path.join(AS, 'phone_mask.png' if m['phone'] else 'win_mask.png'), '-loop', '1', '-framerate', str(FPS), '-t', str(slot), '-i', os.path.join(AS, 'phone_frame.png' if m['phone'] else 'win_glow.png'),
                '-loop', '1', '-framerate', str(FPS), '-t', str(slot), '-i', os.path.join(CP, cap + '.png')]
        sw, sh, ox, oy = (531, 1150, 274, 574) if m['phone'] else (960, 1132, 60, 580)
        clip = f"[1:v]fps={FPS},setpts=(PTS-STARTPTS)/{f},trim=duration={slot},setpts=PTS-STARTPTS,tpad=stop_mode=clone:stop_duration=2,trim=duration={slot},scale={sw}:{sh},format=rgba[c0];[2:v]format=gray,scale={sw}:{sh}[m];[c0][m]alphamerge[win];"
        if m['phone']: stack = f"[0:v][win]overlay={ox}:{oy}:format=auto[b1];[b1][3:v]overlay=140:440:format=auto[b2];"
        else: stack = f"[0:v][3:v]overlay=-60:460:format=auto[b1];[b1][win]overlay={ox}:{oy}:format=auto[b2];"
        capf = "[4:v]format=rgba,fade=in:st=0:d=0.3:alpha=1[cap];[b2][cap]overlay=x=0:y='90+(1-min(t/0.35,1))*(1-min(t/0.35,1))*70':format=auto,format=yuv420p[v]"
        fc = clip + stack + capf
    run(['ffmpeg', '-v', 'error', '-y'] + inp + ['-filter_complex', fc, '-map', '[v]', '-t', str(slot), '-r', str(FPS), '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '17', '-pix_fmt', 'yuv420p', out]); return out
clips = []
for name, slot, cap in PLAN: print('scène', name, flush=True); clips.append((render(name, slot, cap), slot))
# enchaînement avec transitions
inputs = []; fc = ''; prev = '[0:v]'; offs = []; acc = clips[0][1]
for i, (p, d) in enumerate(clips): inputs += ['-i', p]
for k in range(1, len(clips)):
    off = acc - T; offs.append(off); tr = TRANS[(k - 1) % len(TRANS)]; lab = f'[x{k}]' if k < len(clips) - 1 else '[vout]'
    fc += f"{prev}[{k}:v]xfade=transition={tr}:duration={T}:offset={off:.3f}{lab};"; prev = lab; acc += clips[k][1] - T
total = acc; fc = fc.rstrip(';')
silent = os.path.join(BD, 'video-sans-son.mp4'); run(['ffmpeg', '-v', 'error', '-y'] + inputs + ['-filter_complex', fc, '-map', '[vout]', '-r', str(FPS), '-c:v', 'libx264', '-preset', 'medium', '-crf', '19', '-pix_fmt', 'yuv420p', silent])
# ---------- musique synthétique + effets ----------
SR = 44100; N = int((total + 0.6) * SR); rng = np.random.default_rng(3); mix = np.zeros(N, np.float32); t_ = np.arange(N) / SR
BPM = 124; beat = 60 / BPM
def add(sig, start, gain=1.0):
    i = int(start * SR); j = min(N, i + len(sig))
    if i < N and j > i: mix[i:j] += sig[:j - i].astype(np.float32) * gain
def env(n, a=0.002, d=0.2): x = np.arange(n) / SR; return np.minimum(x / a, 1) * np.exp(-x / d)
def kick():
    n = int(0.28 * SR); x = np.arange(n) / SR; f = 45 + 110 * np.exp(-x * 28); ph = 2 * np.pi * np.cumsum(f) / SR; return np.sin(ph) * np.exp(-x * 11)
def hat(open_=False):
    n = int((0.16 if open_ else 0.05) * SR); w = rng.standard_normal(n); w = np.diff(w, prepend=0); return w * env(n, 0.001, 0.07 if open_ else 0.018) * 0.5
def clap():
    n = int(0.22 * SR); w = rng.standard_normal(n); w = np.convolve(w, np.ones(4) / 4, mode='same'); return w * (env(n, 0.001, 0.07) + 0.5 * env(n, 0.001, 0.12) * (np.arange(n) / SR > 0.012))
def tone(freq, dur, kind='saw', a=0.005, d=0.25, rel=0.0):
    n = int(dur * SR); x = np.arange(n) / SR; ph = 2 * np.pi * freq * x
    if kind == 'saw': s = sum(np.sin(ph * h) / h for h in range(1, 9)) * 0.55
    elif kind == 'sq': s = np.sign(np.sin(ph)) * 0.5 + 0.3 * np.sin(ph * 2)
    else: s = np.sin(ph)
    return s * env(n, a, d)
def mtof(m): return 440 * 2 ** ((m - 69) / 12)
prog = [(48, [60, 64, 67]), (43, [59, 62, 67]), (45, [57, 60, 64]), (41, [57, 60, 65])]  # Do – Sol – La mineur – Fa : lumineux et dynamique
steps = int(total / beat) + 4
for b in range(steps):
    t0 = b * beat; bar = b // 4; root, chord = prog[bar % 4]; inbar = b % 4; intro = t0 < 3.0
    if t0 > 0.4: add(kick(), t0, 0.95)
    if t0 >= 3.0 and inbar in (1, 3): add(clap(), t0, 0.55)
    if t0 >= 1.5: add(hat(), t0 + beat / 2, 0.6)
    if t0 >= 7.0 and inbar == 3: add(hat(True), t0 + beat / 2, 0.5)
    for e in range(2):  # croches : basse + arpège
        te = t0 + e * beat / 2
        if t0 >= 1.5: add(tone(mtof(root), beat / 2 * 0.9, 'saw', 0.004, 0.18) * 0.55, te, 0.55)
        if t0 >= 3.0: add(tone(mtof(chord[(b * 2 + e) % 3] + 12), beat / 2, 'sq', 0.003, 0.16) * 0.32, te, 0.45)
    if inbar == 0 and b % 8 in (0, 4):  # nappe
        for m in chord: add(tone(mtof(m), beat * 4, 'sin', 0.25, 1.6) * 0.18, t0, 0.45)
# effets : « whoosh » à chaque transition, « pop » à l'apparition de chaque légende, éclat final
def whoosh(dur=0.55):
    n = int(dur * SR); w = rng.standard_normal(n); x = np.arange(n) / SR; fc = 400 + 5200 * (x / dur) ** 2; y = np.zeros(n); lp = 0
    for i in range(n): a = min(1, 2 * np.pi * fc[i] / SR); lp += a * (w[i] - lp); y[i] = lp
    return y * np.sin(np.pi * np.minimum(x / dur, 1)) ** 1.5
w = whoosh()
for o in offs: add(w, o + T / 2 - 0.25, 0.9)
starts = [0.0]; a_ = clips[0][1]
for k in range(1, len(clips)): starts.append(a_ - T); a_ += clips[k][1] - T
for (name, slot, cap), st in zip(PLAN, starts):
    if cap: add(tone(1180, 0.12, 'sin', 0.002, 0.05) * 0.5, st + 0.22, 0.5); add(tone(1760, 0.12, 'sin', 0.002, 0.05) * 0.4, st + 0.3, 0.4)
add(tone(mtof(84), 1.2, 'sin', 0.003, 0.5) * 0.4, starts[-1] + 0.1, 0.5); add(tone(mtof(88), 1.2, 'sin', 0.003, 0.5) * 0.3, starts[-1] + 0.2, 0.4)
# fondu de fin, limiteur doux, normalisation
fade = np.clip((total + 0.4 - t_) / 1.4, 0, 1); mix *= fade.astype(np.float32); mix = np.tanh(mix * 0.9); mix = mix / max(1e-6, np.abs(mix).max()) * 0.8
wav = os.path.join(BD, 'musique.wav'); pcm = (mix * 32767).astype(np.int16); wf = wave.open(wav, 'wb'); wf.setnchannels(1); wf.setsampwidth(2); wf.setframerate(SR); wf.writeframes(pcm.tobytes()); wf.close()
final = os.path.join(OUT, 'siraj-reel-ar.mp4')
run(['ffmpeg', '-v', 'error', '-y', '-i', silent, '-i', wav, '-t', f'{total:.3f}', '-c:v', 'copy', '-c:a', 'aac', '-b:a', '192k', '-shortest', '-movflags', '+faststart', final])
print('terminé', final, f'{total:.1f} s', os.path.getsize(final) // 1024, 'Ko'); json.dump({'total': total, 'starts': starts, 'plan': PLAN}, open(os.path.join(OUT, 'timeline.json'), 'w'))
