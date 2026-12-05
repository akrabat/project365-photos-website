<?php declare(strict_types=1);

namespace Project365;

use GuzzleHttp\Client;
use RuntimeException;

class PhotoFetcher
{
    private const EXTRAS = 'url_z, date_taken, owner_name'; // 640px images, date photo taken
    private const ALBUM_PER_PAGE = 500;
    private const SEARCH_PER_PAGE = 100;
    private const SEARCH_RUNS = 3;
    private const MAX_ATTEMPTS = 3;
    private const RETRY_DELAY_SECONDS = 2;

    protected $flickrApiKey;
    private Client $client;

    /** @var array<string, string>|null album IDs keyed by year */
    private ?array $albumIds = null;

    public function __construct(?string $flickrApiKey = null)
    {
        $this->flickrApiKey = $flickrApiKey ?? (string)getenv('FLICKR_API_KEY');
        $this->client = new Client(['base_uri' => 'https://api.flickr.com/services/rest']);
    }

    /**
     * Collect all photos in reverse date-taken order from the year's "365: YEAR" album,
     * or from photos with the year's tag if there is no album.
     */
    public function fetchPhotosForYear(string $year, string $flickrUserId) : array
    {
        if (empty($this->flickrApiKey)) {
            throw new RuntimeException("Missing FLICKR_API_KEY");
        }

        $albumId = $this->findAlbumIds($flickrUserId)[$year] ?? null;
        if ($albumId === null) {
            error_log("$year: no 365 album found, searching by tag");
            $photosById = $this->fetchTaggedPhotos($year, $flickrUserId);
        } else {
            $photosById = $this->fetchAlbumPhotos($albumId, $flickrUserId);
        }

        $photos = [];
        foreach ($photosById as $photo) {
            $date = date('Ymd', strtotime($photo['datetaken']));
            $photos[$date] = $photo;
        }
        if (empty($photos)) {
            throw new RuntimeException('No photos returned');
        }
        krsort($photos);

        error_log('Found ' . count($photos) . ' photos.');

        return ['photo' => $photos];
    }

    /**
     * @return array<string, string> album IDs keyed by year, for albums titled "365: YEAR" or "365:YEAR"
     */
    private function findAlbumIds(string $flickrUserId) : array
    {
        if ($this->albumIds !== null) {
            return $this->albumIds;
        }

        $this->albumIds = [];
        $page = 1;
        do {
            $result = $this->callApi('photosets', [
                'method' => 'flickr.photosets.getList',
                'user_id' => $flickrUserId,
                'per_page' => self::ALBUM_PER_PAGE,
                'page' => $page,
            ]);
            foreach ($result['photoset'] ?? [] as $album) {
                if (preg_match('/^365:\s*(\d{4})$/', trim($album['title']['_content'] ?? ''), $matches)) {
                    $this->albumIds[$matches[1]] = (string)$album['id'];
                }
            }
            $page++;
        } while ($page <= (int)$result['pages']);

        return $this->albumIds;
    }

    private function fetchAlbumPhotos(string $albumId, string $flickrUserId) : array
    {
        $photosById = [];
        $page = 1;
        do {
            $result = $this->callApi('photoset', [
                'method' => 'flickr.photosets.getPhotos',
                'photoset_id' => $albumId,
                'user_id' => $flickrUserId,
                'extras' => self::EXTRAS,
                'per_page' => self::ALBUM_PER_PAGE,
                'page' => $page,
            ]);
            foreach ($result['photo'] ?? [] as $photo) {
                $photosById[$photo['id']] = $photo;
            }
            $page++;
        } while ($page <= (int)$result['pages']);

        return $photosById;
    }

    private function fetchTaggedPhotos(string $year, string $flickrUserId) : array
    {
        // Flickr's search omits photos at random, and its total omits them too, so merge several full runs.
        $photosById = [];
        for ($run = 1; $run <= self::SEARCH_RUNS; $run++) {
            $page = 1;
            do {
                $result = $this->callApi('photos', [
                    'method' => 'flickr.photos.search',
                    'user_id' => $flickrUserId,
                    'extras' => self::EXTRAS,
                    'per_page' => self::SEARCH_PER_PAGE,
                    'page' => $page,
                    'sort' => 'date-taken-desc',
                    'tags' => '365:' . $year,
                ]);
                foreach ($result['photo'] ?? [] as $photo) {
                    $photosById[$photo['id']] = $photo;
                }
                $page++;
            } while ($page <= (int)$result['pages']);
        }

        return $photosById;
    }

    /**
     * Call a Flickr API method and return the named element of the response, retrying failed calls.
     */
    private function callApi(string $resultKey, array $parameters) : array
    {
        $urlParameters = [
            'api_key' => $this->flickrApiKey,
            'format' => 'json',
            'nojsoncallback' => 1,
        ] + $parameters;

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $response = $this->client->get('?' . http_build_query($urlParameters));
            $data = json_decode((string)$response->getBody(), true);
            if (($data['stat'] ?? '') === 'ok' && is_array($data[$resultKey] ?? null)) {
                return $data[$resultKey];
            }
            if ($attempt < self::MAX_ATTEMPTS) {
                sleep(self::RETRY_DELAY_SECONDS * $attempt);
            }
        }

        $urlParameters['api_key'] = 'xxxx';
        error_log('Unexpected response from API after ' . self::MAX_ATTEMPTS . ' attempts.');
        error_log('URL parameters: ' . json_encode($urlParameters));
        error_log('API response: ' . $response->getStatusCode());
        error_log('API body: ' . (string)$response->getBody());
        throw new RuntimeException('Unexpected response from API.');
    }
}
