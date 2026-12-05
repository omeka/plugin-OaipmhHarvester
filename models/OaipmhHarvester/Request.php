<?php

class OaipmhHarvester_Request
{
    /**
     * OAI-PMH error code for a repository with no set hierarchy
     */
    const ERROR_CODE_NO_SET_HIERARCHY = 'noSetHierarchy';

    /**
     * @var string
     */
    private $_baseUrl;

    /**
     * @var Zend_Http_Client
     */
    private $_client;

    /**
     * Constructor.
     *
     * @param string $baseUrl
     */
    public function __construct($baseUrl = null)
    {
        if ($baseUrl) {
            $this->setBaseUrl($baseUrl);
        }
    }

    public function setBaseUrl($baseUrl)
    {
        $this->_baseUrl = $baseUrl;
    }

    /**
     * List metadata response formats for the provider.
     *
     * @return array Keyed array, where key is the metadataPrefix and value
     * is the schema.
     */
    public function listMetadataFormats()
    {
        $xml = $this->_makeRequest([
            'verb' => 'ListMetadataFormats',
        ]);
        $formats = [];
        foreach ($xml->ListMetadataFormats->metadataFormat as $format) {
            $prefix = trim((string)$format->metadataPrefix);
            $schema = trim((string)$format->schema);
            $formats[$prefix] = $schema;
        }
        /**
         * It's important to consider that some repositories don't provide 
         * repository
         *  -wide metadata formats. Instead they only provide record level metadata 
         *  formats. Oai_dc is mandatory for all records, so if a
         *  repository doesn't provide metadata formats using ListMetadataFormats, 
         *  only expose the oai_dc prefix. For a data provider that doesn't offer 
         *  repository-wide metadata formats, see: 
         *  http://www.informatik.uni-stuttgart.de/cgi-bin/OAI/OAI.pl
         */
        if (empty($formats)) {
            $formats[OaipmhHarvester_Harvest_OaiDc::METADATA_PREFIX] =
                OaipmhHarvester_Harvest_OaiDc::METADATA_SCHEMA;
        }
        return $formats;
    }

    /**
     * List all records for a given request.
     *
     * @param array $query Args may include: metadataPrefix, set, 
     * resumptionToken, from.
     */
    public function listRecords(array $query = [])
    {
        $query['verb'] = 'ListRecords';
        $xml = $this->_makeRequest($query);
        $response = [
            'records' => $xml->ListRecords->record,
        ];
        if ($error = $this->_getError($xml)) {
            $response['error'] = $error;
        }
        if ($token = $xml->ListRecords->resumptionToken) {
            $response['resumptionToken'] = (string)$token;
        }
        return $response;
    }

    /**
     * List all available sets from the provider.
     *
     * Resumption token can be given for incomplete lists.
     * 
     * @param string|null $resumptionToken
     */
    public function listSets($resumptionToken = null)
    {
        $query = [
            'verb' => 'ListSets',
        ];
        if ($resumptionToken) {
            $query['resumptionToken'] = $resumptionToken;
        }

        $retVal = [];
        try {
            $xml = $this->_makeRequest($query);

            // Handle returned errors, such as "noSetHierarchy". For a data
            // provider that has no set hierarchy, see:
            // http://solarphysics.livingreviews.org/register/oai
            if ($error = $this->_getError($xml)) {
                $retVal['error'] = $error;
                if ($error['code'] ==
                        OaipmhHarvester_Request::ERROR_CODE_NO_SET_HIERARCHY
                ) {
                    $sets = [];
                }
            } else {
                $sets = $xml->ListSets->set;
            }
            if (isset($xml->ListSets->resumptionToken)) {
                $retVal['resumptionToken'] = $xml->ListSets->resumptionToken;
            }
        } catch(Exception $e) {
            // If we're here, the provider didn't even respond with valid XML.
            // Try to continue with no sets.
            $sets = [];
        }

        $retVal['sets'] = $sets;
        return $retVal;
    }

    public function getClient()
    {
        if ($this->_client === null) {
            $this->setClient();
        }
        return $this->_client;
    }

    public function setClient(?Zend_Http_Client $client = null)
    {
        if ($client === null) {
            $client = new Omeka_Http_Client();
        }
        $this->_client = $client;
    }

    private function _getError($xml)
    {
        $error = [];
        if ($xml->error) {
            $error['message'] = (string)$xml->error;
            $error['code'] = $xml->error->attributes()->code;
        }
        return $error;
    }

    private function _makeRequest(array $query)
    {
        $client = $this->getClient();
        $client->setUri($this->_baseUrl);
        $client->setConfig(
            [
                'useragent' => $this->_getUserAgent(),
                'timeout'      => 20
            ]
        );
        $client->setParameterGet($query);
        $response = $client->request('GET');
        if ($response->isSuccessful() && !$response->isRedirect()) {
            libxml_use_internal_errors(true);
            $iter = simplexml_load_string($response->getBody());
            if ($iter === false) {
                $errors = [];
                foreach(libxml_get_errors() as $error) {
                    $errors[] = trim($error->message) . ' on line '
                              . $error->line . ', column '
                              . $error->column;
                }
                _log(
                    "[OaipmhHarvester] Could not parse XML: "
                    . $response->getBody()
                );
                $errStr = join("\n", $errors);
                _log("[OaipmhHarvester] XML errors in document: " . $errStr);
                throw new Zend_Http_Client_Exception(
                    "Error in parsing response XML. XML document had the "
                    . "following errors: \n"
                    . $errStr
                );
            }
            return $iter;
        } else {
            throw new Zend_Http_Client_Exception("Invalid URL ("
                . $response->getStatus() . " " . $response->getMessage()
                . ").");
        }
    }

    private function _getUserAgent()
    {
        try {
            $version = get_plugin_ini('OaipmhHarvester', 'version');
        } catch (Zend_Exception $e) {
            $version = '';
        }
        return 'Omeka OAI-PMH Harvester/' . $version;
    }
}