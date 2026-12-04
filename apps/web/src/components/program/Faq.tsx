type Item = { readonly q: string; readonly a: string };

/** FAQ dengan <details>: dapat dibuka keyboard/pembaca layar tanpa JavaScript. */
export function Faq({ items }: { items: readonly Item[] }) {
  return (
    <div className="grid gap-x-6 gap-y-3 lg:grid-cols-2">
      {items.map((item) => (
        <details key={item.q} className="rounded-xl border border-line bg-paper px-5 py-[17px]">
          <summary className="cursor-pointer text-sm font-bold">{item.q}</summary>
          <p className="mt-2.5 text-[13px] text-muted">{item.a}</p>
        </details>
      ))}
    </div>
  );
}
