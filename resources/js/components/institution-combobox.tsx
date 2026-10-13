import {
    Building2,
    Check,
    ChevronsUpDown,
    Loader2,
    Plus,
    Search,
    X,
} from 'lucide-react';
import React, {
    useCallback,
    useEffect,
    useId,
    useMemo,
    useRef,
    useState,
} from 'react';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';

export type InstitutionItem = {
    id: string;
    name: string;
};

type Props = {
    id?: string;
    name?: string;
    value: string;
    onChange: (value: string) => void;
    initialInstitutions?: InstitutionItem[];
    placeholder?: string;
    disabled?: boolean;
    hasError?: boolean;
    className?: string;
};

function getXsrfToken(): string | undefined {
    if (typeof document === 'undefined') {
        return undefined;
    }

    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : undefined;
}

function normalize(str: string): string {
    return str.trim().replace(/\s+/g, ' ').toLowerCase();
}

function rankInstitutions(
    items: InstitutionItem[],
    query: string,
): InstitutionItem[] {
    const q = normalize(query);

    if (!q) {
        return items;
    }

    return items
        .filter((item) => normalize(item.name).includes(q))
        .sort((a, b) => {
            const normA = normalize(a.name);
            const normB = normalize(b.name);

            if (normA === q && normB !== q) {
                return -1;
            }

            if (normA !== q && normB === q) {
                return 1;
            }

            if (normA.startsWith(q) && !normB.startsWith(q)) {
                return -1;
            }

            if (!normA.startsWith(q) && normB.startsWith(q)) {
                return 1;
            }

            return a.name.localeCompare(b.name, 'id');
        });
}

export function InstitutionCombobox({
    id = 'instansi',
    name = 'instansi',
    value,
    onChange,
    initialInstitutions = [],
    placeholder = 'Pilih atau cari nama instansi...',
    disabled = false,
    hasError = false,
    className,
}: Props) {
    const listboxId = useId();
    const containerRef = useRef<HTMLDivElement>(null);
    const inputRef = useRef<HTMLInputElement>(null);
    const modalInputRef = useRef<HTMLInputElement>(null);

    const [isOpen, setIsOpen] = useState(false);
    const [searchQuery, setSearchQuery] = useState('');
    const [remoteInstitutions, setRemoteInstitutions] = useState<
        InstitutionItem[]
    >([]);
    const [isLoading, setIsLoading] = useState(false);
    const [highlightedIndex, setHighlightedIndex] = useState(-1);

    // Modal state
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [newInstitutionName, setNewInstitutionName] = useState('');
    const [modalError, setModalError] = useState<string | null>(null);
    const [isSaving, setIsSaving] = useState(false);

    // Merge initial and remote institutions without calling setState in an effect
    const allInstitutions = useMemo(() => {
        const byNorm: Record<string, InstitutionItem> = {};

        for (const item of initialInstitutions) {
            byNorm[normalize(item.name)] = item;
        }

        for (const item of remoteInstitutions) {
            byNorm[normalize(item.name)] = item;
        }

        return Object.values(byNorm);
    }, [initialInstitutions, remoteInstitutions]);

    // Debounced backend search
    useEffect(() => {
        const q = normalize(searchQuery);

        if (!isOpen) {
            return;
        }

        const controller = new AbortController();

        const timer = setTimeout(async () => {
            setIsLoading(true);

            try {
                const response = await fetch(
                    `/guestbook/institutions?q=${encodeURIComponent(q)}`,
                    {
                        signal: controller.signal,
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    },
                );

                if (response.ok) {
                    const data: InstitutionItem[] = await response.json();

                    setRemoteInstitutions((prev) => {
                        const byNorm: Record<string, InstitutionItem> = {};

                        for (const item of prev) {
                            byNorm[normalize(item.name)] = item;
                        }

                        for (const item of data) {
                            byNorm[normalize(item.name)] = item;
                        }

                        return Object.values(byNorm);
                    });
                }
            } catch (err: unknown) {
                if (err instanceof Error && err.name === 'AbortError') {
                    return;
                }
            } finally {
                if (!controller.signal.aborted) {
                    setIsLoading(false);
                }
            }
        }, 220);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [searchQuery, isOpen]);

    // Ranked list of options based on current search query
    const filteredInstitutions = useMemo(
        () => rankInstitutions(allInstitutions, searchQuery),
        [allInstitutions, searchQuery],
    );

    // Close dropdown when clicking outside
    useEffect(() => {
        const handleClickOutside = (e: MouseEvent) => {
            if (
                containerRef.current &&
                !containerRef.current.contains(e.target as Node)
            ) {
                setIsOpen(false);
                setSearchQuery('');
            }
        };

        if (isOpen) {
            document.addEventListener('mousedown', handleClickOutside);
        }

        return () => {
            document.removeEventListener('mousedown', handleClickOutside);
        };
    }, [isOpen]);

    const handleSelect = useCallback(
        (selectedName: string) => {
            onChange(selectedName);
            setIsOpen(false);
            setSearchQuery('');
            setHighlightedIndex(-1);
            inputRef.current?.focus();
        },
        [onChange],
    );

    const handleClear = (e: React.MouseEvent) => {
        e.stopPropagation();
        onChange('');
        setSearchQuery('');
        inputRef.current?.focus();
    };

    const openAddModal = (defaultName = '') => {
        setNewInstitutionName(defaultName || searchQuery.trim());
        setModalError(null);
        setIsModalOpen(true);
        setIsOpen(false);
        setTimeout(() => modalInputRef.current?.focus(), 80);
    };

    const handleKeyDown = (e: React.KeyboardEvent<HTMLInputElement>) => {
        if (!isOpen) {
            if (
                e.key === 'ArrowDown' ||
                e.key === 'ArrowUp' ||
                e.key === 'Enter'
            ) {
                e.preventDefault();
                setIsOpen(true);
            }

            return;
        }

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setHighlightedIndex((prev) =>
                prev < filteredInstitutions.length - 1 ? prev + 1 : 0,
            );
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            setHighlightedIndex((prev) =>
                prev > 0 ? prev - 1 : filteredInstitutions.length - 1,
            );
        } else if (e.key === 'Enter') {
            e.preventDefault();

            if (
                highlightedIndex >= 0 &&
                highlightedIndex < filteredInstitutions.length
            ) {
                handleSelect(filteredInstitutions[highlightedIndex].name);
            } else if (filteredInstitutions.length === 1) {
                handleSelect(filteredInstitutions[0].name);
            } else if (filteredInstitutions.length === 0 && searchQuery.trim()) {
                openAddModal(searchQuery.trim());
            }
        } else if (e.key === 'Escape') {
            e.preventDefault();
            setIsOpen(false);
            setSearchQuery('');
        }
    };

    // Check if new modal name matches an existing institution
    const existingMatch = useMemo(() => {
        const norm = normalize(newInstitutionName);

        if (!norm) {
            return null;
        }

        return (
            allInstitutions.find((i) => normalize(i.name) === norm) ?? null
        );
    }, [newInstitutionName, allInstitutions]);

    const handleSaveNewInstitution = async (e?: React.FormEvent) => {
        e?.preventDefault();
        const trimmed = newInstitutionName.trim().replace(/\s+/g, ' ');

        if (!trimmed) {
            setModalError(
                'Nama instansi wajib diisi dan tidak boleh hanya berisi spasi.',
            );
            modalInputRef.current?.focus();

            return;
        }

        // If exact match already exists, directly select it without duplicate insert
        if (existingMatch) {
            handleSelect(existingMatch.name);
            setIsModalOpen(false);

            return;
        }

        setIsSaving(true);
        setModalError(null);

        try {
            const xsrf = getXsrfToken();
            const headers: Record<string, string> = {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            };

            if (xsrf) {
                headers['X-XSRF-TOKEN'] = xsrf;
            }

            const response = await fetch('/guestbook/institutions', {
                method: 'POST',
                headers,
                body: JSON.stringify({ name: trimmed }),
            });

            const result = await response.json();

            if (response.ok && result.name) {
                const addedItem: InstitutionItem = {
                    id: result.id,
                    name: result.name,
                };

                setRemoteInstitutions((prev) => {
                    const norm = normalize(addedItem.name);
                    const exists = prev.some((i) => normalize(i.name) === norm);

                    if (exists) {
                        return prev;
                    }

                    return [...prev, addedItem].sort((a, b) =>
                        a.name.localeCompare(b.name, 'id'),
                    );
                });

                onChange(result.name);
                setIsModalOpen(false);
                setSearchQuery('');
                inputRef.current?.focus();
            } else {
                setModalError(
                    result.message ||
                        result.errors?.name?.[0] ||
                        'Gagal menambahkan instansi.',
                );
            }
        } catch {
            setModalError('Terjadi kesalahan jaringan. Silakan coba kembali.');
        } finally {
            setIsSaving(false);
        }
    };

    return (
        <div ref={containerRef} className={cn('relative w-full', className)}>
            {/* Hidden field for traditional form fallback */}
            <input type="hidden" name={name} value={value} />

            {/* Combobox Trigger & Input Container */}
            <div
                className={cn(
                    'form-control relative flex min-h-[46px] w-full items-center gap-2 rounded-xl border bg-card px-3 py-1.5 transition-all',
                    isOpen
                        ? 'border-primary ring-2 ring-primary/20'
                        : hasError
                          ? 'border-[#ba1a1a]'
                          : 'border-border',
                    disabled && 'pointer-events-none opacity-60',
                )}
                onClick={() => {
                    if (!disabled) {
                        setIsOpen(true);
                        inputRef.current?.focus();
                    }
                }}
            >
                <Building2
                    className="size-4 shrink-0 text-muted-foreground"
                    aria-hidden="true"
                />

                <input
                    ref={inputRef}
                    id={id}
                    type="text"
                    role="combobox"
                    aria-expanded={isOpen}
                    aria-autocomplete="list"
                    aria-controls={listboxId}
                    aria-activedescendant={
                        highlightedIndex >= 0 &&
                        filteredInstitutions[highlightedIndex]
                            ? `instansi-opt-${filteredInstitutions[highlightedIndex].id}`
                            : undefined
                    }
                    disabled={disabled}
                    value={isOpen ? searchQuery : value}
                    placeholder={value ? value : placeholder}
                    autoComplete="off"
                    onChange={(e) => {
                        setSearchQuery(e.target.value);

                        if (!isOpen) {
                            setIsOpen(true);
                        }

                        setHighlightedIndex(0);
                    }}
                    onFocus={() => {
                        setIsOpen(true);
                    }}
                    onKeyDown={handleKeyDown}
                    className="w-full border-none bg-transparent p-0 text-sm font-medium text-foreground placeholder:text-muted-foreground/70 focus:outline-none focus:ring-0"
                />

                <div className="flex shrink-0 items-center gap-1">
                    {value && !isOpen && (
                        <button
                            type="button"
                            onClick={handleClear}
                            aria-label="Hapus instansi terpilih"
                            className="rounded-full p-1 text-muted-foreground transition hover:bg-muted hover:text-foreground"
                        >
                            <X className="size-3.5" />
                        </button>
                    )}

                    {isLoading ? (
                        <Loader2 className="size-4 animate-spin text-primary" />
                    ) : (
                        <ChevronsUpDown
                            className="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                    )}
                </div>
            </div>

            {/* Dropdown Popover */}
            {isOpen && (
                <div
                    id={listboxId}
                    role="listbox"
                    className="neo-raised absolute z-50 mt-1 max-h-72 w-full overflow-hidden rounded-xl border border-border bg-popover shadow-xl"
                >
                    {/* Header info */}
                    <div className="flex items-center justify-between border-b border-border/60 bg-muted/40 px-3 py-2 text-xs text-muted-foreground">
                        <span className="flex items-center gap-1.5 font-medium">
                            <Search className="size-3 text-muted-foreground" />
                            {searchQuery
                                ? `Hasil untuk "${searchQuery}"`
                                : 'Daftar Instansi Terdaftar'}
                        </span>
                        <span className="font-semibold text-foreground/80">
                            {filteredInstitutions.length} instansi
                        </span>
                    </div>

                    {/* Options List */}
                    <div className="max-h-52 overflow-y-auto p-1.5">
                        {filteredInstitutions.length === 0 ? (
                            <div className="py-4 text-center">
                                <p className="text-xs text-muted-foreground">
                                    Instansi{' '}
                                    <span className="font-semibold text-foreground">
                                        &ldquo;{searchQuery}&rdquo;
                                    </span>{' '}
                                    belum terdaftar.
                                </p>
                                <button
                                    type="button"
                                    onClick={() =>
                                        openAddModal(searchQuery.trim())
                                    }
                                    className="mt-2.5 inline-flex items-center gap-1.5 rounded-lg bg-primary/10 px-3 py-1.5 text-xs font-semibold text-primary transition hover:bg-primary/20"
                                >
                                    <Plus className="size-3.5" />
                                    Tambah &ldquo;{searchQuery.trim()}&rdquo;
                                    Baru
                                </button>
                            </div>
                        ) : (
                            filteredInstitutions.map((item, index) => {
                                const isSelected = item.name === value;
                                const isHighlighted =
                                    index === highlightedIndex;

                                return (
                                    <div
                                        key={item.id}
                                        id={`instansi-opt-${item.id}`}
                                        role="option"
                                        aria-selected={isSelected}
                                        onClick={() => handleSelect(item.name)}
                                        onMouseEnter={() =>
                                            setHighlightedIndex(index)
                                        }
                                        className={cn(
                                            'flex cursor-pointer items-center justify-between rounded-lg px-3 py-2 text-sm transition-colors',
                                            isHighlighted &&
                                                'bg-muted font-semibold text-foreground',
                                            isSelected &&
                                                'bg-primary/10 font-bold text-primary',
                                        )}
                                    >
                                        <span className="truncate pr-2">
                                            {item.name}
                                        </span>
                                        {isSelected && (
                                            <Check className="size-4 shrink-0 text-primary" />
                                        )}
                                    </div>
                                );
                            })
                        )}
                    </div>

                    {/* Bottom Add Action Button */}
                    <div className="border-t border-border/60 bg-muted/20 p-1.5">
                        <button
                            type="button"
                            onClick={() => openAddModal()}
                            className="flex w-full items-center justify-center gap-2 rounded-lg border border-dashed border-primary/40 bg-card py-2 text-xs font-semibold text-primary transition hover:border-primary hover:bg-primary/5 active:scale-[0.99]"
                        >
                            <Plus className="size-3.5" />
                            Tambah Instansi Baru
                        </button>
                    </div>
                </div>
            )}

            {/* Modal Dialog: Tambah Instansi Baru */}
            <Dialog open={isModalOpen} onOpenChange={setIsModalOpen}>
                <DialogContent className="sm:max-w-md">
                    <form onSubmit={handleSaveNewInstitution}>
                        <DialogHeader>
                            <DialogTitle className="flex items-center gap-2 text-base font-bold text-foreground">
                                <Building2 className="size-5 text-primary" />
                                Tambah Instansi Baru
                            </DialogTitle>
                            <DialogDescription className="text-xs text-muted-foreground">
                                Masukkan nama instansi resmi pengunjung jika
                                belum terdaftar di sistem.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="my-4 space-y-3">
                            <div>
                                <label
                                    htmlFor="new-institution-name"
                                    className="mb-1.5 block text-xs font-semibold text-foreground"
                                >
                                    Nama Instansi / Lembaga{' '}
                                    <span className="text-[#ba1a1a]">*</span>
                                </label>
                                <input
                                    ref={modalInputRef}
                                    id="new-institution-name"
                                    type="text"
                                    placeholder="Contoh: Universitas Gadjah Mada"
                                    value={newInstitutionName}
                                    disabled={isSaving}
                                    onChange={(e) => {
                                        setNewInstitutionName(e.target.value);
                                        setModalError(null);
                                    }}
                                    className={cn(
                                        'form-control w-full rounded-xl border bg-card px-3.5 py-2 text-sm font-medium text-foreground placeholder:text-muted-foreground/60 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20',
                                        modalError
                                            ? 'border-[#ba1a1a]'
                                            : 'border-border',
                                    )}
                                />
                                {modalError && (
                                    <p className="mt-1.5 text-xs font-medium text-[#ba1a1a]">
                                        {modalError}
                                    </p>
                                )}
                            </div>

                            {/* Similar suggestion alert */}
                            {existingMatch && (
                                <div className="rounded-xl border border-primary/30 bg-primary/5 p-3 text-xs">
                                    <p className="font-semibold text-primary">
                                        Instansi ini sudah terdaftar:
                                    </p>
                                    <p className="mt-0.5 font-bold text-foreground">
                                        &ldquo;{existingMatch.name}&rdquo;
                                    </p>
                                    <button
                                        type="button"
                                        onClick={() => {
                                            handleSelect(existingMatch.name);
                                            setIsModalOpen(false);
                                        }}
                                        className="mt-2 inline-flex items-center gap-1 rounded-md bg-primary px-2.5 py-1 text-xs font-semibold text-primary-foreground transition hover:opacity-90"
                                    >
                                        <Check className="size-3" />
                                        Gunakan Instansi Ini
                                    </button>
                                </div>
                            )}
                        </div>

                        <DialogFooter className="gap-2 sm:gap-0">
                            <DialogClose asChild>
                                <button
                                    type="button"
                                    disabled={isSaving}
                                    className="rounded-xl border border-border px-4 py-2 text-xs font-semibold text-muted-foreground transition hover:bg-muted hover:text-foreground"
                                >
                                    Batal
                                </button>
                            </DialogClose>
                            <button
                                type="submit"
                                disabled={isSaving || !newInstitutionName.trim()}
                                className="inline-flex items-center justify-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-semibold text-primary-foreground shadow-sm transition hover:opacity-90 disabled:opacity-50"
                            >
                                {isSaving ? (
                                    <>
                                        <Loader2 className="size-3.5 animate-spin" />
                                        Menyimpan...
                                    </>
                                ) : (
                                    <>
                                        <Plus className="size-3.5" />
                                        Simpan Instansi
                                    </>
                                )}
                            </button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}
