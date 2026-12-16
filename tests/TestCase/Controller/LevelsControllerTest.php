<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

class LevelsControllerTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = [
        'app.Organizations',
        'app.Roles',
        'app.Users',
    ];

    private int $levelId;

    private int $rateId;

    protected function setUp(): void
    {
        parent::setUp();

        $tables = TableRegistry::getTableLocator();
        $this->session(['Auth' => $tables->get('Users')->get(1)]);
        $this->enableCsrfToken();

        $levels = $tables->get('Levels');
        $level = $levels->newEntity([
            'name' => 'test-level',
            'label' => 'Test Level',
            'payment_amount' => '100.00',
            'color' => '#123456',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $this->assertNotFalse($levels->save($level));
        $this->levelId = (int)$level->id;

        $rates = $tables->get('LevelRates');
        $rate = $rates->newEntity([
            'level_id' => $this->levelId,
            'valid_from' => '2024-01-01',
            'valid_to' => '2024-12-31',
            'payment_amount' => '100.00',
        ]);
        $this->assertNotFalse($rates->save($rate));
        $this->rateId = (int)$rate->id;
    }

    public function testAdminCanAddEditAndDeletePaymentPeriods(): void
    {
        $this->get('/levels/edit/' . $this->levelId);

        $this->assertResponseOk();
        $this->assertResponseContains('Edit payment period');
        $this->assertResponseContains('payment-period-edit-' . $this->rateId);

        $this->post(
            '/levels/edit-rate/' . $this->levelId . '/' . $this->rateId,
            [
                'valid_from' => '2024-01-01',
                'valid_to' => '2024-12-31',
                'payment_amount' => '125.75',
            ]
        );
        $this->assertRedirect('/levels/edit/' . $this->levelId);

        $rates = TableRegistry::getTableLocator()->get('LevelRates');
        $rate = $rates->get($this->rateId);
        $this->assertSame('125.75', $rate->payment_amount);

        $this->post(
            '/levels/add-rate/' . $this->levelId,
            [
                'valid_from' => '2025-01-01',
                'valid_to' => '2025-12-31',
                'payment_amount' => '200.00',
            ]
        );
        $this->assertRedirect('/levels/edit/' . $this->levelId);
        $this->assertSame(2, $rates->find()->where(['level_id' => $this->levelId])->count());

        $newRate = $rates->find()
            ->where(['level_id' => $this->levelId, 'id !=' => $this->rateId])
            ->firstOrFail();
        $this->post('/levels/delete-rate/' . $this->levelId . '/' . $newRate->id);
        $this->assertRedirect('/levels/edit/' . $this->levelId);
        $this->assertSame(1, $rates->find()->where(['level_id' => $this->levelId])->count());
    }

    public function testEditRejectsInvalidAndOverlappingPeriods(): void
    {
        $rates = TableRegistry::getTableLocator()->get('LevelRates');
        $secondRate = $rates->newEntity([
            'level_id' => $this->levelId,
            'valid_from' => '2025-01-01',
            'valid_to' => '2025-12-31',
            'payment_amount' => '200.00',
        ]);
        $this->assertNotFalse($rates->save($secondRate));

        $this->post(
            '/levels/edit-rate/' . $this->levelId . '/' . $this->rateId,
            [
                'valid_from' => '2024-06-01',
                'valid_to' => '2025-06-01',
                'payment_amount' => '300.00',
            ]
        );
        $this->assertRedirect('/levels/edit/' . $this->levelId);

        $rate = $rates->get($this->rateId);
        $this->assertSame('100.00', $rate->payment_amount);
        $this->assertSame('2024-01-01', $rate->valid_from->format('Y-m-d'));

        $this->post(
            '/levels/edit-rate/' . $this->levelId . '/' . $this->rateId,
            [
                'valid_from' => '2024-12-31',
                'valid_to' => '2024-01-01',
                'payment_amount' => '300.00',
            ]
        );
        $this->assertRedirect('/levels/edit/' . $this->levelId);

        $rate = $rates->get($this->rateId);
        $this->assertSame('100.00', $rate->payment_amount);
        $this->assertSame('2024-01-01', $rate->valid_from->format('Y-m-d'));
    }

    public function testAddRejectsMalformedDateWithoutSaving(): void
    {
        $this->post(
            '/levels/add-rate/' . $this->levelId,
            [
                'valid_from' => 'not-a-date',
                'valid_to' => '2025-12-31',
                'payment_amount' => '200.00',
            ]
        );

        $this->assertRedirect('/levels/edit/' . $this->levelId);
        $rates = TableRegistry::getTableLocator()->get('LevelRates');
        $this->assertSame(1, $rates->find()->where(['level_id' => $this->levelId])->count());
    }
}
