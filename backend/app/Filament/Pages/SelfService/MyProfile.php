<?php

namespace App\Filament\Pages\SelfService;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Payroll\Employees\EmployeeResource;
use App\Models\Hr\ChangeRequest;
use App\Services\Hr\EssAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

/** My workspace → My details: contact and emergency details (saved straight away); bank details (changed through HR). */
class MyProfile extends SelfServicePage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-circle';

    protected static ?string $navigationLabel = 'My details';

    protected static ?string $title = 'My details';

    protected static ?string $slug = 'me/profile';

    protected static ?int $navigationSort = -50;

    protected string $view = 'filament.pages.self-service.profile';

    public const EDITABLE = ['phone', 'alt_phone', 'personal_email', 'residential_address', 'residential_postal_code', 'postal_address', 'marital_status', 'home_language',
        'emergency_name', 'emergency_relationship', 'emergency_phone'];

    public ?array $data = [];

    public function mount(): void
    {
        parent::mount();
        $this->form->fill($this->me()->only(self::EDITABLE));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Contact details')->schema([Grid::make(3)->schema([
                TextInput::make('phone')->label('Mobile')->tel()->maxLength(40),
                TextInput::make('alt_phone')->label('Other phone')->tel()->maxLength(40),
                TextInput::make('personal_email')->email()->maxLength(255),
                Select::make('marital_status')->options(['single' => 'Single', 'married' => 'Married', 'divorced' => 'Divorced', 'widowed' => 'Widowed', 'partner' => 'Life partner']),
                TextInput::make('home_language')->maxLength(40),
            ])]),
            Section::make('Address')->schema([Grid::make(2)->schema([
                Textarea::make('residential_address')->rows(3)->maxLength(500),
                Textarea::make('postal_address')->rows(3)->maxLength(500),
                TextInput::make('residential_postal_code')->label('Postal code')->maxLength(10),
            ])]),
            Section::make('Emergency contact')->schema([Grid::make(3)->schema([
                TextInput::make('emergency_name')->label('Name')->maxLength(255),
                TextInput::make('emergency_relationship')->label('Relationship')->maxLength(60),
                TextInput::make('emergency_phone')->label('Phone')->tel()->maxLength(40),
            ])]),
        ])->statePath('data');
    }

    public function save(): void
    {
        $d = $this->form->getState();
        $this->me()->update(array_intersect_key($d, array_flip(self::EDITABLE)));
        Notification::make()->title('Your details are saved')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('bank')->label('Change bank details')->icon('heroicon-o-credit-card')->color('gray')->modalWidth('2xl')
                ->modalDescription('For your security HR checks every change against a bank confirmation letter before your salary goes to a new account.')
                ->schema([
                    Grid::make(2)->schema([
                        Select::make('bank_name')->label('Bank')->options(array_combine(array_keys(EmployeeResource::BANKS), array_keys(EmployeeResource::BANKS)))->required()->live()
                            ->afterStateUpdated(fn ($state, Set $set) => $set('bank_branch_code', EmployeeResource::BANKS[$state] ?? null)),
                        TextInput::make('bank_branch_code')->label('Branch code')->required()->maxLength(10),
                        TextInput::make('bank_account_number')->label('Account number')->required()->maxLength(20),
                        Select::make('bank_account_type')->label('Account type')->options(['current' => 'Current / cheque', 'savings' => 'Savings', 'transmission' => 'Transmission'])->required()->default('current'),
                        TextInput::make('bank_account_holder')->label('Account holder')->required()->maxLength(255)->default(fn () => $this->me()->name),
                        Select::make('bank_relationship')->label('Whose account?')->options(['own' => 'My own', 'joint' => 'Joint', 'third_party' => 'Someone else\'s'])->required()->default('own'),
                    ]),
                    FileUpload::make('proof')->label('Bank confirmation letter / stamped statement')->required()->disk('local')->directory('hr-bank')->visibility('private')
                        ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])->maxSize(8192),
                ])
                ->action(function (array $data) {
                    Acc::orHalt(fn () => EssAccess::requestBankChange($this->me(), $data, $data['proof'] ?? null, Auth::user()), 'Sent to HR for approval');
                }),
        ];
    }

    protected function getViewData(): array
    {
        $e = $this->me()->load(['department', 'position', 'manager']);

        return ['e' => $e, 'pendingBank' => ChangeRequest::query()->where('employee_id', $e->id)->where('status', 'pending')->exists()];
    }
}
