<?php

namespace Hgabka\EmailBundle\Helper;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\File;
use Symfony\Component\Routing\RouterInterface;

use function is_array;
use function is_object;
use function is_string;

use const PHP_URL_PATH;

readonly class ParamSubstituter
{
    /**
     * @param null|array<string, mixed>|string $varChars
     */
    public function __construct(
        protected RequestStack $requestStack,
        protected RouterInterface $router,
        protected MailHelper $mailHelper,
        protected string $cacheDir,
        protected string $projectDir,
        protected array|string|null $varChars,
    ) {
    }

    /**
     * Szöveg paraméterek behelyettesítése.
     *
     * @param array<string, mixed>|string $params
     */
    public function substituteParams(?string $text, array|string $params, bool $normalized = false): ?string
    {
        if (empty($text)) {
            return $text;
        }

        $params = $normalized ? $params : $this->normalizeParams($params);

        $params = $this->addVarChars($params);
        $pattern = '/(<p*>)([\s\S]*?)(<\/p>)/i';

        foreach ($params as $key => $param) {
            if (is_string($param)) {
                $text = strtr($text, [$key => $param]);
            } else {
                if (!is_array($param) || !isset($param['value']) || !is_string($param['value'])) {
                    continue;
                }

                if (isset($param['type']) && 'block' === $param['type']) {
                    $text = preg_replace_callback($pattern, static function (array $matches) use ($key, $param) {
                        if (false === mb_strpos($matches[2], $key)) {
                            return $matches[0];
                        }

                        return '<div>' . str_replace($key, $param['value'], $matches[2]) . '</div>';
                    }, $text);
                }

                $text = str_replace($key, $param['value'], $text);
            }
        }

        return $text;
    }

    /**
     * A HTML content-ben lévő relatív image url-ekből abszolútot csinál.
     */
    public function setAbsoluteImageUrls(?string $html): ?string
    {
        $pattern = '/(<img[^>]+src=["\'])([^"\':]+)(["\'])/i';

        $html = preg_replace_callback($pattern, function (array $matches) {
            return $matches[1] . $this->addHost(trim($matches[2], " '\"")) . $matches[3];
        }, $html);

        $pattern = '/(<input[^>]+src=["\'])([^"\':]+)(["\'])/i';

        return preg_replace_callback($pattern, function (array $matches) {
            return $matches[1] . $this->addHost(trim($matches[2], " '\"")) . $matches[3];
        }, $html);
    }

    /**
     *  Beágyazza a képeket és az src-t a cid-re cseréli.
     */
    public function embedImages(?string $html, Email $email): ?string
    {
        $pattern = '/(<img[^>]+src=["\'])([^"\']+)/i';

        $html = preg_replace_callback($pattern, function (array $matches) use ($email) {
            return $matches[1] . $this->embedImage($matches[2], $email);
        }, $html);

        // A CSS-ben (pl. background: url(...)) a levelezők nem támogatják sem a data: URI-t, sem a cid:-et,
        // ezért itt abszolút URL kerül a relatív helyére. A nem létező fájlokat érintetlenül hagyjuk.
        $pattern = '/(url\s*\(\s*)([\'"]?)([^\'")]+)\2/i';

        return preg_replace_callback($pattern, function (array $matches) {
            $path = trim($matches[3]);

            if (1 === preg_match('#^(data:|cid:|\#)#i', $path)) {
                return $matches[0];
            }

            return $matches[1] . $matches[2] . $this->addHost($path) . $matches[2];
        }, $html);
    }

    public function transferRelativeLinks(?string $html): ?string
    {
        $pattern = '/(<a[^>]+href=["\'])([^"\']+)(["\'])(.*)/i';

        return preg_replace_callback($pattern, function (array $matches) {
            return $matches[1] . $this->addHostToUrl(trim($matches[2], " '\"")) . $matches[3] . $matches[4];
        }, $html);
    }

    /**
     * @param array<string, mixed> $params
     */
    public function prepareHtml(Email $mail, ?string $html, array $params, bool $normalized = false, bool $embedImages = true): ?string
    {
        $html = $this->substituteParams($html, $params, $normalized);
        if ($embedImages) {
            $html = $this->embedImages($html, $mail);
        }

        return $this->transferRelativeLinks($html);
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getVarChars(): array
    {
        $varChars = $this->varChars;
        if (empty($varChars)) {
            return ['prefix' => '%%', 'postfix' => '%%'];
        }
        if (is_string($varChars)) {
            return ['prefix' => $varChars, 'postfix' => $varChars];
        }

        return ['prefix' => $varChars['prefix'] ?? '', 'postfix' => $varChars['postfix'] ?? ''];
    }

    /**
     * @param array<string, mixed>|string $params
     *
     * @return array<string, mixed>
     */
    public function normalizeParams(array|string $params): array
    {
        $normalized = [];

        foreach ($this->removeVarChars($params) as $key => $value) {
            if (is_object($value)) {
                foreach (get_object_vars($value) as $field => $val) {
                    if (!isset($normalized[$key . '.' . strtolower($field)])) {
                        $normalized[$key . '.' . strtolower($field)] = (string) $val;
                    }
                }
                foreach (get_class_methods($value) as $field) {
                    if (!isset($normalized[$key . '.' . $field]) && method_exists($value, $field)) {
                        $normalized[$key . '.' . $field] = (string) $value->$field();
                    }
                }
            }
            $normalized[$key] = empty($value) ? '' : $value;
        }

        return $normalized;
    }

    public function removeVarChars(mixed $data): mixed
    {
        if (!is_array($data)) {
            return $this->removeVarCharsFromString($data);
        }
        if (empty($data)) {
            return $data;
        }

        $res = [];
        foreach ($data as $key => $value) {
            $res[$this->removeVarCharsFromString($key)] = $value;
        }

        return $res;
    }

    public function addVarChars(mixed $data): mixed
    {
        if (!is_array($data)) {
            return $this->addVarCharsToString($data);
        }
        if (empty($data)) {
            return $data;
        }

        $res = [];
        foreach ($data as $key => $value) {
            $res[$this->addVarCharsToString($key)] = $value;
        }

        return $res;
    }

    /**
     * Embeddel egy képet és visszaadja a cid-et.
     *
     * A Content-ID a fájl tartalmának hash-e, ezért ugyanaz a kép egy levélben csak egyszer kerül be,
     * a csatolt rész neve pedig az eredeti fájlnév (nem a Content-ID), így a levelező értelmes nevet lát.
     */
    protected function embedImage(string $url, Email $email): string
    {
        if (!str_starts_with($url, 'http://') && !str_starts_with($url, 'https://')) {
            $file = $this->projectDir . '/web/' . $url;
            if (!is_file($file)) {
                $file = $this->projectDir . '/public/' . $url;

                if (!is_file($file)) {
                    return $url;
                }
            }
        } else {
            $file = $this->downloadRemoteImage($url);
            if (null === $file) {
                return $url;
            }
        }

        $contentId = md5_file($file) . '@hg_email';

        if (array_any($email->getAttachments(), static fn (DataPart $part): bool => $part->hasContentId() && $part->getContentId() === $contentId)) {
            return 'cid:' . $contentId;
        }

        $part = new DataPart(new File($file), basename($file))->asInline();
        $part->setContentId($contentId);
        $email->addPart($part);

        return 'cid:' . $contentId;
    }

    /**
     * Letölt egy távoli képet a cache-be (a már letöltöttet egy napig újra felhasználja).
     */
    protected function downloadRemoteImage(string $url): ?string
    {
        $name = basename((string) parse_url($url, PHP_URL_PATH));
        if ('' === $name || '.' === $name) {
            $name = 'image';
        }

        $dir = $this->cacheDir . '/mailimages/' . md5($url);
        $file = $dir . '/' . $name;

        if (is_file($file) && filemtime($file) > time() - 86400) {
            return $file;
        }

        $content = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 5]]));
        if (false === $content) {
            return is_file($file) ? $file : null;
        }

        if (!is_dir($dir) && !@mkdir($dir, 0o777, true) && !is_dir($dir)) {
            return null;
        }

        file_put_contents($file, $content);

        return $file;
    }

    /**
     * Abszolút url-t generál a relatívból.
     */
    protected function addHost(string $url): string
    {
        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://') || str_starts_with($url, '//')) {
            return $url;
        }

        $file = $this->projectDir . '/web/' . $url;
        if (!is_file($file)) {
            $file = $this->projectDir . '/public/' . $url;
        }

        if (!is_file($file)) {
            return $url;
        }

        return $this->getSchemeAndHttpHost() . $url;
    }

    protected function getSchemeAndHttpHost(): string
    {
        $request = $this->requestStack->getCurrentRequest();
        $context = $this->router->getContext();

        return $request ? $request->getSchemeAndHttpHost() : ($context->getScheme() . '://' . $context->getHost());
    }

    /**
     * Abszolút url-t generál a relatívból.
     */
    protected function addHostToUrl(string $url): string
    {
        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            return $url;
        }

        return $this->getSchemeAndHttpHost() . $url;
    }

    protected function removeVarCharsFromString(mixed $string): mixed
    {
        if (!is_string($string)) {
            return $string;
        }
        $varChars = $this->getVarChars();
        if (!empty($varChars['prefix'])) {
            $len = mb_strlen($varChars['prefix'], 'utf-8');
            $first = mb_substr($string, 0, $len, 'utf-8');
            if ($first === $varChars['prefix']) {
                $string = mb_substr($string, $len, null, 'utf-8');
            }
        }
        if (!empty($varChars['postfix'])) {
            $len = mb_strlen($varChars['postfix'], 'utf-8');
            $last = mb_substr($string, -$len, $len, 'utf-8');
            if ($last === $varChars['postfix']) {
                $string = mb_substr($string, 0, mb_strlen($string, 'utf-8') - $len, 'utf-8');
            }
        }

        return $string;
    }

    protected function addVarCharsToString(mixed $string): mixed
    {
        if (!is_string($string)) {
            return $string;
        }
        $string = $this->removeVarCharsFromString($string);
        $varChars = $this->getVarChars();

        if (!empty($varChars['prefix'])) {
            $string = $varChars['prefix'] . $string;
        }
        if (!empty($varChars['postfix'])) {
            $string .= $varChars['postfix'];
        }

        return $string;
    }
}
