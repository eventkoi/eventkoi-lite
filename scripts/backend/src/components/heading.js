import { cn } from "@/lib/utils";

const sizes = {
  h1: "text-2xl",
  h2: "text-xl",
  h3: "text-xl",
  h4: "text-base",
};

export function Heading({
  level = 1,
  ariaLevel,
  pageTitle = false,
  tagline = null,
  className,
  children,
}) {
  // `level` sets the look. Each screen has one level-1 title, so sections
  // drawn at size 3 are marked as level 2 and size 4 as level 3. A screen
  // title drawn smaller still marks itself as level 1 with `pageTitle`.
  const semantic = pageTitle ? 1 : level >= 3 ? level - 1 : level;
  const Tag = `h${semantic}`;

  return (
    <div className={cn("grid gap-1", className)}>
      <Tag
        aria-level={ariaLevel}
        className={cn(
          sizes[`h${level}`],
          "font-medium text-foreground tracking-tight scroll-m-20"
        )}
      >
        {children}
      </Tag>
      {tagline && (
        <span className="block text-sm text-muted-foreground font-normal">
          {tagline}
        </span>
      )}
    </div>
  );
}
