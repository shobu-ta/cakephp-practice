<?php
// src/Model/Table/ArticlesTable.php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\ORM\Query;
use Cake\Validation\Validator;
use Cake\Utility\Text;
use Cake\Event\EventInterface;

class ArticlesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        // created / modified を自動保存
        $this->addBehavior('Timestamp');

        // Articles ⇔ Tags（多対多）
        $this->belongsToMany('Tags', [
        'joinTable' => 'articles_tags',
        'dependent' => true
    ]);
    }

    /**
     * 保存前処理
     */
    public function beforeSave(EventInterface $event, $entity, $options)
    {
        // slug 自動生成
        if ($entity->isNew() && !$entity->slug) {
            $sluggedTitle = Text::slug($entity->title);
            $entity->slug = substr($sluggedTitle, 0, 191);
        }

        // タグ文字列があれば、Tagsエンティティに変換
        if (!empty($entity->tag_string)) {
            $entity->tags = $this->_buildTags($entity->tag_string);
        }
    }

    /**
     * タグ検索用カスタムファインダー
     */
    public function findTagged(Query $query, array $options)
    {
        $columns = [
            'Articles.id',
            'Articles.user_id',
            'Articles.title',
            'Articles.body',
            'Articles.published',
            'Articles.created',
            'Articles.slug',
        ];

        $query = $query
            ->select($columns)
            ->distinct($columns);

        if (empty($options['tags'])) {
            // タグが指定されていない場合（タグなし記事）
            $query->leftJoinWith('Tags')
                ->where(['Tags.title IS' => null]);
        } else {
            // 指定されたタグを1つ以上持つ記事
            $query->innerJoinWith('Tags')
                ->where(['Tags.title IN' => $options['tags']]);
        }

        return $query->group(['Articles.id']);
    }

    /**
     * バリデーション
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->notEmptyString('title')
            ->minLength('title', 10)
            ->maxLength('title', 255)

            ->notEmptyString('body')
            ->minLength('body', 10);

        return $validator;
    }

    /**
     * タグ文字列 → Tagsエンティティ配列に変換
     */
    protected function _buildTags(string $tagString): array
    {
        // ① 文字列を配列に分割
        $newTags = explode(',', $tagString);

        // ② 空白を削除
        $newTags = array_map('trim', $newTags);

        // ③ 空の要素を削除
        $newTags = array_filter($newTags);

        // ④ 重複削除
        $newTags = array_unique($newTags);

        $out = [];

        // ⑤ 既存タグを取得
        $query = $this->Tags->find()
            ->where(['Tags.title IN' => $newTags]);

        // ⑥ 既存タグを newTags から除外
        foreach ($query->all()->extract('title') as $existing) {
            $index = array_search($existing, $newTags, true);
            if ($index !== false) {
                unset($newTags[$index]);
            }
        }

        // ⑦ 既存タグを追加
        foreach ($query as $tag) {
            $out[] = $tag;
        }

        // ⑧ 新規タグを作成して追加
        foreach ($newTags as $tag) {
            $out[] = $this->Tags->newEntity(['title' => $tag]);
        }

        return $out;
    }
}
