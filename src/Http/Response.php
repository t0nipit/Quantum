<?php
namespace Quantum\Http;

class Response
{
    protected int $status = 200;
    protected array $headers = [];
    protected string $body = '';

    /**
     * Sets the HTTP status code for the response.
     *
     * @param int $code The HTTP status code to set.
     * @return self
     */
    public function setStatus(int $code): self
    {
        $this->status = $code;
        return $this;
    }

    /**
     * Adds a header to the response.
     *
     * @param string $name The name of the header.
     * @param string $value The value of the header.
     * @return self
     */
    public function header(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    /**
     * Appends text to the response body.
     *
     * @param string $text The text to append.
     * @return self
     */
    public function write(string $text): self
    {
        $this->body .= $text;
        return $this;
    }

    /**
     * Sends the response to the client.
     */
    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $k => $v) {
                header("{$k}: {$v}");
            }
        }
        echo $this->body;
    }
}