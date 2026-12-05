import { Icon } from "@/components/icons";

export function BrandMark({ size = "md" }: { size?: "sm" | "md" }) {
  const box = size === "sm" ? "size-9" : "size-[41px]";
  return (
    <span className={`grid ${box} place-items-center rounded-[11px] bg-orange text-ink`}>
      <Icon name="arrow" className="size-[27px] [stroke-width:3]" />
    </span>
  );
}

export function BrandLockup({ subtitle, inverted = false }: { subtitle: string; inverted?: boolean }) {
  return (
    <span className="flex items-center gap-[11px] font-extrabold leading-[1.1] tracking-[-0.55px]">
      <BrandMark />
      <span>
        BUKA JALAN
        <small
          className={`mt-[5px] block text-[9px] font-bold tracking-[1.5px] ${inverted ? "text-[#aeb6bf]" : "text-muted"}`}
        >
          {subtitle}
        </small>
        <span className="sr-only"> — beranda</span>
      </span>
    </span>
  );
}
