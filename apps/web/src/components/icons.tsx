/** Ikon garis dari sprite prototipe P1 (stroke currentColor). Dekoratif → aria-hidden. */
const paths = {
  arrow: <path d="M5 19 19 5M8 5h11v11" />,
  right: <path d="M4 12h16m-6-6 6 6-6 6" />,
  calendar: (
    <>
      <rect x="3" y="5" width="18" height="16" rx="2" />
      <path d="M7 3v4m10-4v4M3 10h18" />
    </>
  ),
  clock: (
    <>
      <circle cx="12" cy="12" r="9" />
      <path d="M12 7v5l3 2" />
    </>
  ),
  video: (
    <>
      <rect x="3" y="6" width="13" height="12" rx="2" />
      <path d="m16 10 5-3v10l-5-3" />
    </>
  ),
  users: (
    <>
      <circle cx="9" cy="8" r="3" />
      <path d="M2 20v-2a7 7 0 0 1 14 0v2m1-15a3 3 0 0 1 0 6m4 9v-2a7 7 0 0 0-3-5" />
    </>
  ),
  compass: (
    <>
      <circle cx="12" cy="12" r="9" />
      <path d="m16 8-3 5-5 3 3-5Z" />
    </>
  ),
  connect: <path d="m9 7 3-3 4 1 5 5-5 5m-1-5-5 5-7-7 5-4m-3 9 6 6 3-3" />,
  check: <path d="m4 12 5 5L20 6" />,
  brief: (
    <>
      <rect x="3" y="7" width="18" height="14" rx="2" />
      <path d="M8 7V4h8v3M3 12h18m-11 0v3h4v-3" />
    </>
  ),
  book: <path d="M12 6C8 3 5 4 3 5v14c4-2 7-1 9 1 2-2 5-3 9-1V5c-3-1-6-2-9 1Zm0 0v14" />,
  bulb: <path d="M8 15a7 7 0 1 1 8 0l-1 3H9Zm1 6h6" />,
  mic: (
    <>
      <rect x="9" y="2" width="6" height="12" rx="3" />
      <path d="M5 10v2a7 7 0 0 0 14 0v-2m-7 9v3" />
    </>
  ),
  shield: (
    <>
      <path d="M12 3 4 6v6c0 5 5 8 8 9 3-1 8-4 8-9V6Z" />
      <path d="m8 12 3 3 5-5" />
    </>
  ),
  search: (
    <>
      <circle cx="11" cy="11" r="7" />
      <path d="m20 20-3.5-3.5" />
    </>
  ),
  menu: <path d="M4 7h16M4 12h16M4 17h16" />,
  home: <path d="m3 10 9-7 9 7v10H3zM9 20v-7h6v7" />,
  grid: (
    <>
      <rect x="3" y="3" width="7" height="7" rx="1" />
      <rect x="14" y="3" width="7" height="7" rx="1" />
      <rect x="3" y="14" width="7" height="7" rx="1" />
      <rect x="14" y="14" width="7" height="7" rx="1" />
    </>
  ),
  lock: (
    <>
      <rect x="5" y="10" width="14" height="11" rx="2" />
      <path d="M8 10V7a4 4 0 0 1 8 0v3" />
    </>
  ),
  step: <path d="m4 18 6-6 4 4 7-10M15 6h6v6" />,
  external: <path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5" />,
  close: <path d="M6 6l12 12M18 6 6 18" />,
} as const;

export type IconName = keyof typeof paths;

export function Icon({ name, className = "size-[22px]" }: { name: IconName; className?: string }) {
  return (
    <svg
      viewBox="0 0 24 24"
      aria-hidden="true"
      focusable="false"
      className={`shrink-0 fill-none stroke-current [stroke-linecap:round] [stroke-linejoin:round] [stroke-width:1.9] ${className}`}
    >
      {paths[name]}
    </svg>
  );
}
