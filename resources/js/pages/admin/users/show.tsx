import HeadingSmall from '@/components/heading-small';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import UsersLayout from '@/layouts/users/layout';
import { edit, index } from '@/routes/admin/users';
import { BreadcrumbItem, User } from '@/types';
import { Head, Link } from '@inertiajs/react';
import dayjs from 'dayjs';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Users',
        href: index().url,
    },
    {
        title: 'Manage user information',
        href: '',
    },
];

export default function UsersShow({ user }: { user: User }) {
    const deletionAudit = user.deletion_audit;
    const tabletGuestRemoval = deletionAudit?.tablet_guest_removal;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Manage user information" />

            <UsersLayout id_record={user.id}>
                <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto">
                    <div className="flex items-center justify-between">
                        <HeadingSmall title="User information" description="Manage user infromation" />

                        {!user.deleted_at && (
                            <Button asChild>
                                <Link href={edit(user.id)}>Edit user</Link>
                            </Button>
                        )}
                    </div>

                    <div className="space-y-6">
                        <Card className="mt-0">
                            <CardContent className="space-y-6">
                                <div className="grid gap-2">
                                    <Label htmlFor="name">Name</Label>

                                    <p>{user.name}</p>
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="email">Email</Label>

                                    <p>{user.email}</p>
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="type">Type</Label>

                                    <p>{user.is_admin ? <Badge variant="destructive">Admin</Badge> : <Badge>Customer</Badge>}</p>
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="phone">Phone</Label>

                                    <p>{user.phone ? user.phone : '-'}</p>
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="status">Status</Label>

                                    <p>
                                        {user.deleted_at ? (
                                            <Badge variant="destructive">Deleted</Badge>
                                        ) : user.status ? (
                                            <Badge>Active</Badge>
                                        ) : (
                                            <Badge variant="destructive">Inactive</Badge>
                                        )}
                                    </p>
                                </div>

                                {user.deleted_at && (
                                    <div className="grid gap-2">
                                        <Label htmlFor="deleted_by">Deleted by</Label>

                                        <p>
                                            {deletionAudit?.type === 'self'
                                                ? 'Self'
                                                : deletionAudit?.actor
                                                  ? `${deletionAudit.actor.name} (${deletionAudit.actor.email})`
                                                  : tabletGuestRemoval
                                                    ? 'No authenticated user'
                                                    : 'Unknown/system'}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {deletionAudit?.deleted_at ? dayjs(deletionAudit.deleted_at).format('DD MMM YYYY, HH:mm') : '-'}
                                        </p>
                                    </div>
                                )}

                                {user.deleted_at && tabletGuestRemoval && (
                                    <dl className="grid gap-2">
                                        <dt className="text-sm font-medium">Deletion source</dt>
                                        <dd>Tablet guest removal</dd>
                                        <dt className="text-sm font-medium">Matched tablet</dt>
                                        <dd>
                                            {tabletGuestRemoval.device_name} ({tabletGuestRemoval.device_id})
                                        </dd>
                                        <dt className="text-sm font-medium">Linked tablet owner</dt>
                                        <dd>
                                            {tabletGuestRemoval.owner_user_id === null
                                                ? 'No linked account'
                                                : `${tabletGuestRemoval.owner_name ?? 'Account'} (#${tabletGuestRemoval.owner_user_id})`}
                                        </dd>
                                        <dt className="text-sm font-medium">Request device record</dt>
                                        <dd>#{tabletGuestRemoval.request_device_id}</dd>
                                        <dt className="text-sm font-medium">Guest profile ID</dt>
                                        <dd>{tabletGuestRemoval.guest_id}</dd>
                                    </dl>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </UsersLayout>
        </AppLayout>
    );
}
