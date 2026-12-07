<?php

namespace App\Filament\Resources\ProviderApplications;

use App\Filament\Resources\ProviderApplications\Pages\EditProviderApplication;
use App\Filament\Resources\ProviderApplications\Pages\ListProviderApplications;
use App\Filament\Resources\ProviderApplications\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\ProviderApplications\Schemas\ProviderApplicationForm;
use App\Filament\Resources\ProviderApplications\Tables\ProviderApplicationsTable;
use App\Models\ProviderApplication;
use App\Services\Crm\ProviderGate;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * Provider onboarding: applications from the public "For Providers" form and app sign-ups go through the locked
 * two-stage gate (App\Services\Crm\ProviderGate) before a Clinic / DoctorProfile / Pharmacy goes live.
 * Stage 1 (intake) needs provider-applications.edit; stage 2 (verify & approve) needs provider-verification.approve
 * and a different person from the intake officer and the recruiter. Before the gate migration has run this stays
 * super-admin only, as before.
 */
class ProviderApplicationResource extends Resource
{
    use \App\Filament\Concerns\ChecksPermissions;

    protected static function permissionKey(): string
    {
        return 'provider-applications';
    }

    protected static ?string $model = ProviderApplication::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?int $navigationSort = 13;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return ProviderGate::ready() ? \App\Services\Crm\Crm::GROUP : 'System';
    }

    public static function getNavigationLabel(): string
    {
        return ProviderGate::ready() ? 'Provider onboarding' : 'Provider Applications';
    }

    public static function getModelLabel(): string
    {
        return 'provider application';
    }

    /** Staff allowed by role (or the super admin); before the gate exists, the super admin only. */
    private static function allowed(string $ability): bool
    {
        $u = Auth::user();
        if (! $u) {
            return false;
        }
        if (! ProviderGate::ready() && ! $u->isSuperAdmin()) {
            return false;
        }

        return $u->hasPermission(static::permissionKey().'.'.$ability)
            || ($ability === 'view' && ProviderGate::ready() && $u->hasPermission(ProviderGate::PERMISSION));
    }

    /** May change the application's details (not just verify it). */
    public static function canChangeDetails(): bool
    {
        return static::allowed('edit');
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        return static::allowed('view') ? $query : $query->whereRaw('1 = 0');
    }

    public static function getNavigationBadge(): ?string
    {
        if (! ProviderGate::ready() || ! static::allowed('view')) {
            return null;
        }
        $n = ProviderApplication::query()->whereIn('status', [ProviderApplication::STATUS_SUBMITTED, ProviderApplication::STATUS_UNDER_REVIEW])->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Applications waiting for intake or verification';
    }

    public static function canViewAny(): bool
    {
        return static::allowed('view');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** Verifiers open the record too (to verify), but only editors change the details. */
    public static function canEdit($record): bool
    {
        return static::allowed('edit') || (ProviderGate::ready() && (bool) Auth::user()?->hasPermission(ProviderGate::PERMISSION));
    }

    public static function canDelete($record): bool
    {
        return (bool) Auth::user()?->isSuperAdmin() && static::allowed('delete') && $record->status !== ProviderApplication::STATUS_APPROVED;
    }

    public static function form(Schema $schema): Schema
    {
        return ProviderApplicationForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProviderApplicationsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            DocumentsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProviderApplications::route('/'),
            'edit' => EditProviderApplication::route('/{record}/edit'),
        ];
    }
}
