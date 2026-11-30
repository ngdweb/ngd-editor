{{--
    A small colourful scene with a filter applied — an approximate preview of how the
    filter looks. @param string $uid (unique per page)  @param string|null $matrix
    (feColorMatrix values; null = unfiltered)  @param string $class  @param bool $photo
    (adds an empty <image> slot a script can fill with the admin's own photo)
--}}
@php $u = $uid; $matrix = $matrix ?? null; @endphp
<svg class="{{ $class ?? 'flt-swatch' }}" viewBox="0 0 120 80" preserveAspectRatio="xMidYMid slice" role="img" aria-label="Filter preview">
    <defs>
        <linearGradient id="sky-{{ $u }}" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#6fb7f2"/><stop offset="1" stop-color="#ffd3a1"/>
        </linearGradient>
        @if ($matrix !== null)
            <filter id="flt-{{ $u }}" color-interpolation-filters="sRGB" x="0" y="0" width="100%" height="100%">
                <feColorMatrix type="matrix" values="{{ $matrix }}" data-matrix/>
            </filter>
        @endif
    </defs>
    <g @if ($matrix !== null) filter="url(#flt-{{ $u }})" @endif>
        <rect width="120" height="80" fill="url(#sky-{{ $u }})"/>
        <circle cx="88" cy="24" r="11" fill="#ffb02e"/>
        <path d="M0 58 Q30 38 60 54 T120 50 V80 H0Z" fill="#7cc576"/>
        <path d="M0 66 Q40 52 80 64 T120 62 V80 H0Z" fill="#3e8e4f"/>
        <rect x="16" y="50" width="16" height="13" fill="#f4f1ea"/>
        <path d="M14 51 L24 42 L34 51Z" fill="#d1495b"/>
        <circle cx="70" cy="70" r="2.4" fill="#e63946"/>
        <circle cx="78" cy="72" r="2.4" fill="#f4a261"/>
        <circle cx="86" cy="69" r="2.4" fill="#9b5de5"/>
        @if (!empty($photo))
            <image data-photo href="" x="0" y="0" width="120" height="80" preserveAspectRatio="xMidYMid slice" visibility="hidden"/>
        @endif
    </g>
</svg>
