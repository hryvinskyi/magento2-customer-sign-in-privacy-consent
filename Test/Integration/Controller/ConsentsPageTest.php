<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\CustomerSignInPrivacyConsent\Test\Integration\Controller;

use Hryvinskyi\CustomerSignInFrontend\Test\Integration\Fixture\Container;
use Hryvinskyi\CustomerSignInFrontend\Test\Integration\Fixture\StorefrontTestCase;
use Hryvinskyi\PrivacyConsentApi\Api\Data\ConsentAction;
use Hryvinskyi\PrivacyConsentFrontend\Test\Integration\Fixture\Consents;
use Hryvinskyi\PrivacyConsentFrontend\Test\Integration\Fixture\Givens;
use Hryvinskyi\PrivacyConsentFrontend\Test\Integration\Fixture\Journal;
use Magento\Customer\Test\Fixture\Customer as CustomerFixture;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;

/**
 * A store that requires a second sign-in step from the General group: a signed-in customer who owes one, and has not
 * set one up, still opens the consents page of My Account and withdraws a consent there, because withdrawing a
 * consent stays as easy as giving it. Neither request is sent to Sign-in & Security.
 */
#[AppArea('frontend')]
#[DbIsolation(true)]
class ConsentsPageTest extends StorefrontTestCase
{
    /**
     * The id of the General customer group the platform installs
     */
    private const GENERAL = 1;

    private const SET_UP_ROUTE = 'customersignin/security';

    private const CONSENT_TITLE = 'Marketing mails';

    #[
        Config('customer_sign_in/general/require_second_step', 1, ScopeInterface::SCOPE_WEBSITE, 'base'),
        Config(
            'customer_sign_in/general/require_second_step_groups',
            self::GENERAL,
            ScopeInterface::SCOPE_WEBSITE,
            'base'
        ),
        DataFixture(CustomerFixture::class, ['group_id' => self::GENERAL], 'customer')
    ]
    public function testACustomerWhoOwesASecondStepOpensTheConsentsPageOfMyAccount(): void
    {
        $this->givenConsentOf($this->signInCustomerWhoOwesASecondStep());

        $this->get('privacyconsent/consents');

        self::assertStringNotContainsString(self::SET_UP_ROUTE, $this->location());
        self::assertSame(200, $this->httpResponse()->getHttpResponseCode());
        self::assertStringContainsString(self::CONSENT_TITLE, $this->body());
    }

    #[
        Config('customer_sign_in/general/require_second_step', 1, ScopeInterface::SCOPE_WEBSITE, 'base'),
        Config(
            'customer_sign_in/general/require_second_step_groups',
            self::GENERAL,
            ScopeInterface::SCOPE_WEBSITE,
            'base'
        ),
        DataFixture(CustomerFixture::class, ['group_id' => self::GENERAL], 'customer')
    ]
    public function testACustomerWhoOwesASecondStepWithdrawsAConsentOnTheConsentsPage(): void
    {
        $customerId = $this->signInCustomerWhoOwesASecondStep();
        $this->givenConsentOf($customerId);

        $this->post('privacyconsent/consents/withdraw', ['consent' => 'marketing']);

        $rows = Journal::rows();
        self::assertStringNotContainsString(self::SET_UP_ROUTE, $this->location());
        self::assertSame(
            [ConsentAction::Given, ConsentAction::Withdrawn],
            array_map(static fn ($row): ConsentAction => $row->getAction(), $rows)
        );
        self::assertSame($customerId, $rows[1]->getCustomerId());
    }

    /**
     * Sign in the customer of the data fixture, who has no second step
     *
     * @return int The customer's id
     */
    private function signInCustomerWhoOwesASecondStep(): int
    {
        $customerId = Container::fixtureId('customer');
        $this->session()->loginById($customerId);

        return $customerId;
    }

    /**
     * An optional consent the customer gave earlier
     *
     * @param int $customerId
     * @return void
     */
    private function givenConsentOf(int $customerId): void
    {
        $consent = Consents::save(
            'marketing',
            'Send me offers.',
            null,
            false,
            ['registration'],
            0,
            null,
            self::CONSENT_TITLE
        );
        Givens::byCustomer($consent, $customerId, Container::fixtureEmail('customer'), 'registration');
    }
}
