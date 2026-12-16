import * as React from 'react';
import { Check, ChevronsUpDown, X } from 'lucide-react';
import { cn } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import {
  Command,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
} from '@/components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import type { ComboboxOption } from '@/components/ui/combobox';

interface MultiComboboxProps {
  options: ComboboxOption[];
  /** Selected option values. Empty means no filter. */
  values: string[];
  onValuesChange: (values: string[]) => void;
  /** Shown when nothing is selected. */
  placeholder?: string;
  /** Plural noun for the "3 customers" label. */
  noun?: string;
  searchPlaceholder?: string;
  emptyText?: string;
  className?: string;
}

export function MultiCombobox({
  options,
  values,
  onValuesChange,
  placeholder = 'All',
  noun = 'selected',
  searchPlaceholder = 'Search...',
  emptyText = 'No results found.',
  className,
}: MultiComboboxProps) {
  const [open, setOpen] = React.useState(false);

  const toggle = (value: string) =>
    onValuesChange(values.includes(value) ? values.filter((v) => v !== value) : [...values, value]);

  const label =
    values.length === 0
      ? placeholder
      : values.length === 1
        ? (options.find((o) => o.value === values[0])?.label ?? placeholder)
        : `${values.length} ${noun}`;

  return (
    <Popover open={open} onOpenChange={setOpen}>
      <PopoverTrigger asChild>
        <Button
          variant="outline"
          role="combobox"
          aria-expanded={open}
          className={cn(
            'w-full justify-between font-normal h-10',
            values.length === 0 && 'text-muted-foreground',
            className,
          )}
        >
          <span className="truncate">{label}</span>
          <ChevronsUpDown className="ml-2 h-4 w-4 shrink-0 opacity-50" />
        </Button>
      </PopoverTrigger>
      <PopoverContent className="w-[--radix-popover-trigger-width] min-w-64 p-0" align="start">
        <Command>
          <CommandInput placeholder={searchPlaceholder} />
          <CommandList>
            <CommandEmpty>{emptyText}</CommandEmpty>
            <CommandGroup>
              {options.map((opt) => (
                // The value doubles as the search text; it includes the id so that
                // two options with the same name stay separate.
                <CommandItem key={opt.value} value={`${opt.label} #${opt.value}`} onSelect={() => toggle(opt.value)}>
                  <Check className={cn('mr-2 h-4 w-4 shrink-0', values.includes(opt.value) ? 'opacity-100' : 'opacity-0')} />
                  {opt.label}
                </CommandItem>
              ))}
            </CommandGroup>
          </CommandList>
        </Command>
        {values.length > 0 && (
          <button
            type="button"
            onClick={() => onValuesChange([])}
            className="flex w-full items-center justify-center gap-1 border-t border-border py-2 text-xs text-muted-foreground hover:text-foreground"
          >
            <X className="h-3 w-3" /> Clear selection ({values.length})
          </button>
        )}
      </PopoverContent>
    </Popover>
  );
}
