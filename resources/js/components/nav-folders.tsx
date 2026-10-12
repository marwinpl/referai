import { Form, Link, usePage } from '@inertiajs/react';
import { MoreVertical } from 'lucide-react';
import { useState } from 'react';
import MatchFolderController from '@/actions/App/Http/Controllers/MatchFolderController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuAction,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { MatchFolder } from '@/types';

// The query-param key/value DashboardController::index() reads to filter
// the list — mirrors the former analyses/index.tsx's folderKey() scheme,
// just read from the URL instead of client-only state.
const FOLDER_PARAM = 'folder';
const UNASSIGNED_VALUE = 'unassigned';

function activeFolderParam(pageUrl: string): string | null {
    const query = pageUrl.split('?')[1];

    return query ? new URLSearchParams(query).get(FOLDER_PARAM) : null;
}

// The ⋮ menu + its two Dialogs for one real folder. Moved from the former
// analyses/index.tsx's FolderMenu, swapping its Button trigger for
// SidebarMenuAction so it sits correctly inside a sidebar row (and
// disappears entirely when the sidebar is collapsed to icons).
function FolderActions({ folder }: { folder: MatchFolder }) {
    const [renameOpen, setRenameOpen] = useState(false);
    const [deleteOpen, setDeleteOpen] = useState(false);

    return (
        <>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <SidebarMenuAction showOnHover>
                        <MoreVertical />
                        <span className="sr-only">Opcje folderu</span>
                    </SidebarMenuAction>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" side="right">
                    <DropdownMenuItem onSelect={() => setRenameOpen(true)}>
                        Zmień nazwę
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        variant="destructive"
                        onSelect={() => setDeleteOpen(true)}
                    >
                        Usuń folder
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>

            <Dialog open={renameOpen} onOpenChange={setRenameOpen}>
                <DialogContent>
                    <DialogTitle>Zmień nazwę folderu</DialogTitle>
                    <DialogDescription>
                        Podaj nową nazwę folderu „{folder.name}”.
                    </DialogDescription>

                    <Form
                        {...MatchFolderController.update.form(folder.id)}
                        options={{ preserveScroll: true }}
                        onSuccess={() => setRenameOpen(false)}
                        className="space-y-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor={`folder-name-${folder.id}`}>
                                        Nazwa folderu
                                    </Label>

                                    <Input
                                        id={`folder-name-${folder.id}`}
                                        name="name"
                                        defaultValue={folder.name}
                                        required
                                    />

                                    <InputError message={errors.name} />
                                </div>

                                <DialogFooter className="gap-2">
                                    <DialogClose asChild>
                                        <Button variant="secondary">
                                            Anuluj
                                        </Button>
                                    </DialogClose>

                                    <Button disabled={processing} asChild>
                                        <button type="submit">Zapisz</button>
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>

            <Dialog open={deleteOpen} onOpenChange={setDeleteOpen}>
                <DialogContent>
                    <DialogTitle>Usunąć folder „{folder.name}”?</DialogTitle>
                    <DialogDescription>
                        Klipy z tego folderu zostaną zachowane w historii —
                        stracą jedynie przypisanie do folderu.
                    </DialogDescription>

                    <Form
                        {...MatchFolderController.destroy.form(folder.id)}
                        options={{ preserveScroll: true }}
                    >
                        {({ processing }) => (
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button variant="secondary">Anuluj</Button>
                                </DialogClose>

                                <Button
                                    variant="destructive"
                                    disabled={processing}
                                    asChild
                                >
                                    <button type="submit">Usuń folder</button>
                                </Button>
                            </DialogFooter>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
        </>
    );
}

/**
 * The sidebar's folder list — moved out of the former analyses/index.tsx
 * page into permanent nav, per the redesign: folders are reachable (and
 * filter the dashboard via `?folder=`) from anywhere in the app, not just
 * from a dedicated Historia page.
 */
export function NavFolders({ folders }: { folders: MatchFolder[] }) {
    const activeParam = activeFolderParam(usePage().url);

    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarGroupLabel>Foldery</SidebarGroupLabel>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        asChild
                        isActive={activeParam === null}
                        tooltip={{ children: 'Wszystkie analizy' }}
                    >
                        <Link
                            href={dashboard()}
                            prefetch
                            data-testid="folder-button-all"
                        >
                            <span>Wszystkie analizy</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>

                <SidebarMenuItem>
                    <SidebarMenuButton
                        asChild
                        isActive={activeParam === UNASSIGNED_VALUE}
                        tooltip={{ children: 'Bez folderu' }}
                    >
                        <Link
                            href={dashboard({
                                query: { [FOLDER_PARAM]: UNASSIGNED_VALUE },
                            })}
                            prefetch
                            data-testid={`folder-button-${UNASSIGNED_VALUE}`}
                        >
                            <span>Bez folderu</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>

                {folders.map((folder) => (
                    <SidebarMenuItem key={folder.id}>
                        <SidebarMenuButton
                            asChild
                            isActive={activeParam === String(folder.id)}
                            tooltip={{ children: folder.name }}
                        >
                            <Link
                                href={dashboard({
                                    query: { [FOLDER_PARAM]: folder.id },
                                })}
                                prefetch
                                data-testid={`folder-button-${folder.id}`}
                            >
                                <span>{folder.name}</span>
                            </Link>
                        </SidebarMenuButton>
                        <FolderActions folder={folder} />
                    </SidebarMenuItem>
                ))}
            </SidebarMenu>
        </SidebarGroup>
    );
}
