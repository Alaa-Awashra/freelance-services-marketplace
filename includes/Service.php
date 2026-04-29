<?php
declare(strict_types=1);

final class Service
{

  private $service_id;
  private $title;
  private $price;
  private $delivery_time;
  private $revisions;
  private $thumbnail;

  private $freelancer_id;
  private $freelancer_name;

  private $category_id;
  private $category_name;

  private $created_at;
  private $added_at;

  public function __construct(array $data)
  {
    $this->hydrate($data);
    if (empty($this->added_at)) {
      $this->added_at = date('Y-m-d H:i:s');
    }
  }


  public function __unserialize(array $data): void
  {
    $this->hydrate($data);
    if (empty($this->added_at)) {
      $this->added_at = date('Y-m-d H:i:s');
    }
  }

  public function __serialize(): array
  {
    return [
      'service_id'      => (int)$this->service_id,
      'title'           => (string)$this->title,
      'price'           => (float)$this->price,
      'delivery_time'   => (int)$this->delivery_time,
      'revisions'       => (int)$this->revisions,
      'thumbnail'       => (string)$this->thumbnail,

      'freelancer_id'   => (int)$this->freelancer_id,
      'freelancer_name' => (string)$this->freelancer_name,

      'category_id'     => (int)$this->category_id,
      'category_name'   => (string)$this->category_name,

      'created_at'      => (string)$this->created_at,
      'added_at'        => (string)$this->added_at,
    ];
  }

  private function hydrate(array $d): void
  {

    $this->service_id    = (int)($d['service_id'] ?? $d['id'] ?? 0);
    $this->title         = (string)($d['title'] ?? $d['service_title'] ?? '');
    $this->price         = (float)($d['price'] ?? 0);


    $this->delivery_time = (int)($d['delivery_time'] ?? $d['delivery_days'] ?? 0);


    $rawRev = $d['revisions'] ?? $d['revisions_included'] ?? 0;
    $rawRev = is_string($rawRev) ? trim($rawRev) : $rawRev;
    $this->revisions = (is_numeric($rawRev) ? (int)$rawRev : 0);

    $this->thumbnail     = (string)($d['thumbnail'] ?? $d['main_image_path'] ?? $d['image_1'] ?? $d['image'] ?? '');

    $this->freelancer_id   = (int)($d['freelancer_id'] ?? $d['user_id'] ?? 0);
    $this->freelancer_name = (string)($d['freelancer_name'] ?? $d['seller_name'] ?? '');

    $this->category_id   = (int)($d['category_id'] ?? 0);
    $this->category_name = (string)($d['category_name'] ?? $d['category'] ?? '');

    $this->created_at    = (string)($d['created_at'] ?? '');
    $this->added_at      = (string)($d['added_at'] ?? $d['added_to_cart_timestamp'] ?? '');
  }


  public function getFormattedPrice(): string
  {
    return '$' . number_format((float)$this->price, 2);
  }

  public function getFormattedDelivery(): string
  {
    return ((int)$this->delivery_time) . ' days';
  }

  public function getRevisionsIncluded(): int
  {
    return (int)$this->revisions;
  }

  public function getRevisionsText(): string
  {
    $rev = (int)$this->revisions;
    return ($rev <= 0) ? 'Unlimited' : (string)$rev;
  }

  public function calculateServiceFee(): float
  {
    return round(((float)$this->price) * 0.05, 2);
  }

  public function getTotalWithFee(): float
  {
    return round(((float)$this->price) + $this->calculateServiceFee(), 2);
  }

  public function getAddedAt(): string { return (string)$this->added_at; }

  public function getAddedAtText(): string
  {
    $t = (string)$this->added_at;
    $ts = strtotime($t);
    return ($ts !== false) ? date('Y-m-d H:i', $ts) : $t;
  }
  
  public function getServiceId(): int { return (int)$this->service_id; }
  public function getTitle(): string { return (string)$this->title; }
  public function getPrice(): float { return (float)$this->price; }
  public function getThumbnail(): string { return (string)$this->thumbnail; }
  public function getMainImagePath(): string { return (string)$this->thumbnail; }

  public function getFreelancerId(): int { return (int)$this->freelancer_id; }
  public function getFreelancerName(): string { return (string)$this->freelancer_name; }

  public function getCategoryName(): string { return (string)$this->category_name; }
  public function getCategory(): string { return (string)$this->category_name; }
}
