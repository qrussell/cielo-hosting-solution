<?php
/**
 * SkyHS Enom Domain Purchase Class
 *
 * @package Hosting_Solution
 */

defined( 'ABSPATH' ) || exit;

class SkyHSHOSO_Enom_Domain_Purchase {
    private $apiEndpoint;
    private $accountId;
    private $apiToken;
    private $clientDetails = [];
    private $domainDetails = [];

    public function __construct($accountId, $apiToken) {
        $this->accountId = $accountId;
        $this->apiToken = $apiToken;
    }

    public function setApiEndpoint($endpoint) {
        $this->apiEndpoint = $endpoint;
    }

    public function setClientDetails($firstName, $lastName, $organization, $address1, $city, $stateProvince, $postalCode, $country, $email, $phone) {
        $this->clientDetails = [
            'RegistrantFirstName' => $firstName,
            'RegistrantLastName' => $lastName,
            'RegistrantOrganizationName' => $organization,
            'RegistrantAddress1' => $address1,
            'RegistrantCity' => $city,
            'RegistrantStateProvince' => $stateProvince,
            'RegistrantPostalCode' => $postalCode,
            'RegistrantCountry' => $country,
            'RegistrantEmailAddress' => $email,
            'RegistrantPhone' => $phone
        ];
    }

    public function setDomainDetails($sld, $tld, $numYears = 1) {
        $this->domainDetails = [
            'SLD' => $sld,
            'TLD' => $tld,
            'NumYears' => $numYears
        ];
    }

    public function purchaseDomain() {
        $params = array_merge(
            [
                'Command' => 'Purchase',
                'UID' => $this->accountId,
                'PW' => $this->apiToken,
                'EndUserIP' => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
                'UseDNS' => 'default',
                'ResponseType' => 'xml'
            ],
            $this->clientDetails,
            $this->domainDetails
        );

        $url = $this->apiEndpoint . '?' . http_build_query($params);

        $response = wp_remote_get($url, array(
            'timeout' => 60 // Increase timeout to 60 seconds
        ));
        
        if (is_wp_error($response)) {
            throw new Exception("API request failed: " . esc_html( $response->get_error_message() ) );
        }

        $body = wp_remote_retrieve_body($response);
        $xml = simplexml_load_string($body);

        if (!$xml) {
            throw new Exception("Failed to parse API response");
        }

        if ((int)$xml->ErrCount > 0) {
            throw new Exception( esc_html( (string) $xml->errors->Err1 ) );
        }

        return [
            'OrderID' => (string)$xml->OrderID,
            'TotalCharged' => (string)$xml->TotalCharged,
            'RegistryExpDate' => (string)$xml->RegistryExpDate
        ];
    }
}
