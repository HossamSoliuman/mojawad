<!DOCTYPE html>
<html lang="ar">
<head>
<meta charset="utf-8">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Aref+Ruqaa:wght@400;700&family=Reem+Kufi:wght@400..700&family=Tajawal:wght@400;500;700&display=swap">
@php($tilawaTitle = trim((string) ($tilawaTitle ?? '')))
@php($surahName = trim((string) ($surahName ?? '')))
@php($qariName = trim((string) ($qariName ?? '')))
@php($rareBadge = trim((string) ($rareBadge ?? '')))
@php($extraText = trim((string) ($extraText ?? '')))
@php($surahLine = $surahName !== '' ? 'سورة '.$surahName : $tilawaTitle)
@php($descPoints = collect(preg_split('/(?<=[.!؟?])\s+|\R+/u', $extraText) ?: [])->map(fn ($point) => trim((string) $point))->filter()->values())
@php($descPoints = $descPoints->count() > 4 ? $descPoints->take(3)->push($descPoints->slice(3)->implode(' ')) : $descPoints)
@php($qariDisplayName = $qariName !== '' && ! str_starts_with($qariName, 'الشيخ') ? 'الشيخ '.$qariName : $qariName)
@php($h = fn (float $ratio): int => (int) round($height * $ratio))
@php($w = fn (float $ratio): int => (int) round($width * $ratio))
<style>
  * { margin: 0; padding: 0; box-sizing: border-box; }
  html, body { width: {{ $width }}px; height: {{ $height }}px; background: #060504; }
  .card {
    position: relative;
    direction: ltr;
    display: flex;
    width: {{ $width }}px; height: {{ $height }}px;
    background: radial-gradient(ellipse at 28% 46%, #1d160a 0%, #0b0907 48%, #040403 100%);
    overflow: hidden;
    font-family: 'Tajawal', sans-serif;
    color: #fff;
  }
  .pattern {
    position: absolute; z-index: 0; inset: 0;
    pointer-events: none;
    opacity: .07;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='120' height='120' viewBox='0 0 120 120'%3E%3Cg fill='none' stroke='%23e1b84f' stroke-width='1'%3E%3Crect x='35' y='35' width='50' height='50'/%3E%3Crect x='35' y='35' width='50' height='50' transform='rotate(45 60 60)'/%3E%3Ccircle cx='60' cy='60' r='12'/%3E%3Cpath d='M0 60h23M97 60h23M60 0v23M60 97v23'/%3E%3C/g%3E%3C/svg%3E");
    background-size: {{ $h(0.11) }}px {{ $h(0.11) }}px;
    -webkit-mask-image: radial-gradient(ellipse at 28% 46%, #000 0%, rgba(0,0,0,.3) 45%, transparent 72%);
    mask-image: radial-gradient(ellipse at 28% 46%, #000 0%, rgba(0,0,0,.3) 45%, transparent 72%);
  }
  .glow {
    position: absolute; z-index: 0;
    left: {{ $w(0.08) }}px; top: {{ $h(0.12) }}px;
    width: {{ $w(0.44) }}px; height: {{ $h(0.66) }}px;
    background: radial-gradient(ellipse, rgba(225,170,50,.2), transparent 66%);
    pointer-events: none;
  }
  .brand {
    position: absolute; z-index: 6;
    top: {{ $h(0.055) }}px; left: {{ $w(0.035) }}px;
    display: flex; align-items: center;
    gap: {{ $w(0.007) }}px;
  }
  .brand svg { width: {{ $h(0.032) }}px; height: {{ $h(0.04) }}px; }
  .brand-name {
    font-family: 'Reem Kufi', sans-serif; font-weight: 600;
    font-size: {{ $h(0.03) }}px;
    color: rgba(255,253,247,.82);
  }
  .social {
    position: absolute; z-index: 6;
    top: {{ $h(0.12) }}px; left: {{ $w(0.035) }}px;
    display: flex; flex-direction: column; align-items: flex-start;
    gap: {{ $h(0.012) }}px;
  }
  .soc {
    display: flex; align-items: center;
    gap: {{ $w(0.006) }}px;
    color: rgba(207,214,221,.72);
    font-family: 'Tajawal', sans-serif; font-weight: 500;
    font-size: {{ $h(0.021) }}px;
  }
  .soc svg { width: {{ $h(0.024) }}px; height: {{ $h(0.024) }}px; }
  .soc.yt svg { fill: #FF0000; }
  .soc.fb svg { fill: #1877F2; }
  .soc.ig svg { fill: url(#igGrad); }
  .text {
    position: relative; z-index: 5;
    direction: rtl;
    width: 54%;
    display: flex; flex-direction: column; justify-content: center; align-items: flex-start;
    text-align: right;
    padding: {{ $h(0.07) }}px {{ $w(0.045) }}px {{ $h(0.33) }}px {{ $w(0.09) }}px;
  }
  .badge {
    display: inline-flex; align-items: center;
    gap: {{ $w(0.008) }}px;
    margin-bottom: {{ $h(0.02) }}px;
    padding: {{ $h(0.004) }}px {{ $w(0.016) }}px {{ $h(0.01) }}px;
    border-radius: {{ $h(0.012) }}px;
    background: linear-gradient(180deg, #f6d77e 0%, #d9a83a 100%);
    color: #1a1206;
    font-family: 'Reem Kufi', sans-serif; font-weight: 700;
    font-size: {{ $h(0.042) }}px;
    line-height: 1.3;
    box-shadow: 0 0 {{ $h(0.04) }}px rgba(233,180,70,.35), 0 {{ $h(0.008) }}px {{ $h(0.02) }}px rgba(0,0,0,.5);
    transform: rotate(-2deg);
  }
  .badge::before {
    content: '';
    width: {{ $h(0.012) }}px; height: {{ $h(0.012) }}px;
    background: #1a1206;
    transform: rotate(45deg);
  }
  .kicker {
    font-family: 'Reem Kufi', sans-serif; font-weight: 600;
    font-size: {{ $h(0.04) }}px;
    word-spacing: .22em;
    color: #e9c46a;
    line-height: 1.3;
  }
  .surah {
    font-family: 'Aref Ruqaa', serif; font-weight: 700;
    font-size: {{ $h(0.15) }}px;
    line-height: 1.32;
    padding: .02em 0 .2em;
    margin: -.12em 0 -.16em;
    background: linear-gradient(180deg, #ffffff 0%, #fff6dc 55%, #f0cf78 100%);
    -webkit-background-clip: text; background-clip: text;
    color: transparent;
    filter: drop-shadow(0 {{ $h(0.01) }}px {{ $h(0.02) }}px rgba(0,0,0,.75));
    white-space: nowrap;
  }
  .surah.long { font-size: {{ $h(0.1) }}px; white-space: normal; text-wrap: balance; }
  .qari-row {
    display: flex; align-items: center;
    gap: {{ $w(0.014) }}px;
    margin-top: {{ $h(0.026) }}px;
  }
  .qari {
    font-family: 'Reem Kufi', sans-serif; font-weight: 700;
    font-size: {{ $h(0.06) }}px;
    line-height: 1.3;
    color: #fff;
    text-shadow: 0 {{ $h(0.006) }}px {{ $h(0.02) }}px rgba(0,0,0,.7);
  }
  .wave { display: flex; align-items: center; gap: {{ $h(0.006) }}px; height: {{ $h(0.05) }}px; }
  .wave i { display: block; width: {{ $h(0.006) }}px; border-radius: 99px; background: #e9c46a; box-shadow: 0 0 {{ $h(0.01) }}px rgba(233,196,106,.6); }
  .desc {
    position: absolute; z-index: 6;
    left: {{ $w(0.06) }}px; right: {{ $w(0.045) }}px; bottom: {{ $h(0.06) }}px;
    direction: rtl;
    display: flex; align-items: stretch;
    border: 1px solid rgba(225,184,79,.2);
    border-radius: {{ $h(0.016) }}px;
    background: linear-gradient(270deg, rgba(22,17,9,.92), rgba(10,8,6,.8));
    box-shadow: 0 {{ $h(0.014) }}px {{ $h(0.045) }}px rgba(0,0,0,.6), inset 0 1px 0 rgba(225,184,79,.16);
    overflow: hidden;
  }
  .desc-label {
    flex-shrink: 0;
    display: flex; flex-direction: column; align-items: center; justify-content: center;
    gap: {{ $h(0.01) }}px;
    width: {{ $w(0.1) }}px;
    background: linear-gradient(180deg, rgba(225,184,79,.16), rgba(225,184,79,.06));
    border-left: 1px solid rgba(225,184,79,.28);
    color: #e9c46a;
    font-family: 'Reem Kufi', sans-serif; font-weight: 700;
    font-size: {{ $h(0.028) }}px;
    line-height: 1.25;
    text-align: center;
  }
  .desc-label svg { width: {{ $h(0.042) }}px; height: {{ $h(0.042) }}px; }
  .desc-points {
    flex: 1; min-width: 0;
    display: flex; flex-direction: column; justify-content: center;
    gap: {{ $h(0.012) }}px;
    padding: {{ $h(0.024) }}px {{ $w(0.02) }}px;
    list-style: none;
  }
  .desc-points li {
    position: relative;
    padding-right: {{ $w(0.016) }}px;
    font-family: 'Tajawal', sans-serif; font-weight: 500;
    font-size: {{ $h(0.025) }}px;
    line-height: 1.6;
    text-align: right;
    color: rgba(255,255,255,.76);
    text-wrap: pretty;
  }
  .desc-points li::before {
    content: '';
    position: absolute; right: 0; top: .66em;
    width: {{ $h(0.009) }}px; height: {{ $h(0.009) }}px;
    background: #e1b84f;
    transform: rotate(45deg);
  }
  .desc-points li:first-child {
    font-weight: 700;
    font-size: {{ $h(0.028) }}px;
    color: #fff6dc;
  }
  .photo {
    position: relative; z-index: 2; width: 46%;
    background: #0a0a08;
  }
  .photo img {
    position: absolute; inset: 0;
    width: 100%; height: 100%;
    object-fit: cover;
    object-position: center top;
    filter: grayscale(1) sepia(.18) contrast(1.22) brightness(.98);
  }
  .photo .rim {
    position: absolute; z-index: 1; inset: 0;
    background: radial-gradient(ellipse at 60% 30%, rgba(240,200,110,.16), transparent 60%);
    mix-blend-mode: screen;
  }
  .photo .fade {
    position: absolute; z-index: 2; inset: 0;
    background:
      linear-gradient(90deg, #0b0907 0%, rgba(11,9,7,.75) 9%, rgba(11,9,7,.15) 26%, rgba(11,9,7,0) 38%),
      linear-gradient(0deg, rgba(4,4,3,.9) 0%, rgba(4,4,3,.3) 18%, rgba(4,4,3,0) 32%),
      linear-gradient(180deg, rgba(4,4,3,.3) 0%, transparent 16%);
  }
  .photo .corner {
    position: absolute; z-index: 3;
    width: {{ $h(0.07) }}px; height: {{ $h(0.07) }}px;
    border-color: #e1b84f; border-style: solid;
  }
  .photo .corner.tr { top: {{ $h(0.045) }}px; right: {{ $h(0.045) }}px; border-width: 3px 3px 0 0; }
  .subtitle-shade {
    position: absolute; z-index: 4; left: 0; right: 0; bottom: 0;
    height: {{ $h(0.4) }}px;
    background: linear-gradient(0deg, rgba(4,4,3,.85), rgba(4,4,3,0));
    pointer-events: none;
  }
</style>
</head>
<body>
  <div class="card">
    <div class="pattern"></div>
    <div class="glow"></div>
    <div class="brand">
      <svg viewBox="0 0 120 150" fill="none"><path d="M22 134 L22 62 Q22 24 60 12 Q98 24 98 62 L98 134 Z" fill="rgba(29,185,84,.12)" stroke="#1DB954" stroke-width="6" stroke-linejoin="round"/><g fill="#E9C46A"><rect x="41.5" y="98" width="5" height="24" rx="2.5"/><rect x="50.5" y="82" width="5" height="40" rx="2.5"/><rect x="59.5" y="66" width="5" height="56" rx="2.5"/><rect x="68.5" y="82" width="5" height="40" rx="2.5"/><rect x="77.5" y="98" width="5" height="24" rx="2.5"/></g></svg>
      <span class="brand-name">مجوّد</span>
    </div>
    @if(! empty($social))
      <div class="social">
        @if(!empty($social['youtube']))
          <span class="soc yt"><svg viewBox="0 0 576 512"><path d="M549.655 124.083c-6.281-23.65-24.787-42.276-48.284-48.597C458.781 64 288 64 288 64S117.22 64 74.629 75.486c-23.497 6.322-42.003 24.947-48.284 48.597-11.412 42.867-11.412 132.305-11.412 132.305s0 89.438 11.412 132.305c6.281 23.65 24.787 41.5 48.284 47.821C117.22 448 288 448 288 448s170.78 0 213.371-11.486c23.497-6.321 42.003-24.171 48.284-47.821 11.412-42.867 11.412-132.305 11.412-132.305s0-89.438-11.412-132.305zm-317.51 213.508V175.185l142.739 81.205-142.739 81.201z"/></svg>{{ $social['youtube'] }}</span>
        @endif
        @if(!empty($social['facebook']))
          <span class="soc fb"><svg viewBox="0 0 320 512"><path d="M279.14 288l14.22-92.66h-88.91v-60.13c0-25.35 12.42-50.06 52.24-50.06h40.42V6.26S260.43 0 225.36 0c-73.22 0-121.08 44.38-121.08 124.72v70.62H22.89V288h81.39v224h100.17V288z"/></svg>{{ $social['facebook'] }}</span>
        @endif
        @if(!empty($social['website']))
          <span class="soc web"><svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="#e9c46a" stroke-width="2"/><path d="M2 12h20M12 2c3 3 3 17 0 20M12 2c-3 3-3 17 0 20" stroke="#e9c46a" stroke-width="2"/></svg>{{ $social['website'] }}</span>
        @endif
        @if(!empty($social['instagram']))
          <span class="soc ig"><svg viewBox="0 0 448 512"><defs><linearGradient id="igGrad" x1="0" y1="1" x2="1" y2="0"><stop offset="0" stop-color="#feda75"/><stop offset=".3" stop-color="#fa7e1e"/><stop offset=".55" stop-color="#d62976"/><stop offset=".8" stop-color="#962fbf"/><stop offset="1" stop-color="#4f5bd5"/></linearGradient></defs><path d="M224.1 141c-63.6 0-114.9 51.3-114.9 114.9s51.3 114.9 114.9 114.9S339 319.5 339 255.9 287.7 141 224.1 141zm0 189.6c-41.1 0-74.7-33.5-74.7-74.7s33.5-74.7 74.7-74.7 74.7 33.5 74.7 74.7-33.6 74.7-74.7 74.7zm146.4-194.3c0 14.9-12 26.8-26.8 26.8-14.9 0-26.8-12-26.8-26.8s12-26.8 26.8-26.8 26.8 12 26.8 26.8zm76.1 27.2c-1.7-35.9-9.9-67.7-36.2-93.9-26.2-26.2-58-34.4-93.9-36.2-37-2.1-147.9-2.1-184.9 0-35.8 1.7-67.6 9.9-93.9 36.1s-34.4 58-36.2 93.9c-2.1 37-2.1 147.9 0 184.9 1.7 35.9 9.9 67.7 36.2 93.9s58 34.4 93.9 36.2c37 2.1 147.9 2.1 184.9 0 35.9-1.7 67.7-9.9 93.9-36.2 26.2-26.2 34.4-58 36.2-93.9 2.1-37 2.1-147.8 0-184.8zM398.8 388c-7.8 19.6-22.9 34.7-42.6 42.6-29.5 11.7-99.5 9-132.1 9s-102.7 2.6-132.1-9c-19.6-7.8-34.7-22.9-42.6-42.6-11.7-29.5-9-99.5-9-132.1s-2.6-102.7 9-132.1c7.8-19.6 22.9-34.7 42.6-42.6 29.5-11.7 99.5-9 132.1-9s102.7-2.6 132.1 9c19.6 7.8 34.7 22.9 42.6 42.6 11.7 29.5 9 99.5 9 132.1s2.7 102.7-9 132.1z"/></svg>{{ $social['instagram'] }}</span>
        @endif
      </div>
    @endif
    <div class="text">
      @if($rareBadge !== '')
        <div class="badge">{{ $rareBadge }}</div>
      @endif
      @if($surahName !== '')
        <div class="kicker">{{ \App\Support\TilawaTitle::isFull($tilawaTitle) ? 'تلاوة كاملة' : 'ما تيسر من' }}</div>
      @endif
      @if($surahLine !== '')
        <div @class(['surah', 'long' => mb_strlen($surahLine) > 14])>{{ $surahLine }}</div>
      @endif
      @if($qariDisplayName !== '')
        <div class="qari-row">
          <div class="qari">{{ $qariDisplayName }}</div>
          <div class="wave">
            @foreach([.35, .7, 1, .55, .85, .4, .65, .3] as $bar)
              <i style="height: {{ (int) round($height * 0.05 * $bar) }}px"></i>
            @endforeach
          </div>
        </div>
      @endif
    </div>
    <div class="photo">
      @if($qariImage)
        <img src="{{ $qariImage }}" alt="">
      @endif
      <div class="rim"></div>
      <div class="fade"></div>
      <div class="corner tr"></div>
    </div>
    <div class="subtitle-shade"></div>
    @if($extraText !== '')
      <div class="desc">
        <div class="desc-label">
          <svg viewBox="0 0 24 24" fill="none" stroke="#e9c46a" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 6.5C10.2 5 7.6 4.5 4 4.5v13c3.6 0 6.2.5 8 2 1.8-1.5 4.4-2 8-2v-13c-3.6 0-6.2.5-8 2z"/><path d="M12 6.5v13"/></svg>
          <span>عن التلاوة</span>
        </div>
        <ul class="desc-points">
          @foreach($descPoints as $point)
            <li>{{ $point }}</li>
          @endforeach
        </ul>
      </div>
    @endif
  </div>
</body>
</html>
