<?php

// Only the most common messages are translated; anything missing falls back to English.
return [
    'required' => ':attribute 为必填项。',
    'email' => ':attribute 必须是有效的电邮地址。',
    'numeric' => ':attribute 必须是数字。',
    'integer' => ':attribute 必须是整数。',
    'date' => ':attribute 不是有效的日期。',
    'unique' => ':attribute 已被使用。',
    'exists' => '所选的 :attribute 无效。',
    'confirmed' => ':attribute 两次输入不一致。',
    'after' => ':attribute 必须晚于 :date。',
    'after_or_equal' => ':attribute 必须等于或晚于 :date。',
    'min' => [
        'numeric' => ':attribute 不能小于 :min。',
        'string' => ':attribute 至少需要 :min 个字符。',
    ],
    'max' => [
        'numeric' => ':attribute 不能大于 :max。',
        'string' => ':attribute 不能超过 :max 个字符。',
    ],

    'attributes' => [
        'username' => '用户名',
        'password' => '密码',
        'captcha' => '验证码',
        'name' => '姓名',
        'email' => '电邮',
        'start_date' => '开始日期',
        'end_date' => '结束日期',
        'start_time' => '开始时间',
        'end_time' => '结束时间',
        'monthly_fee' => '每月费用',
        'commission_percent' => '佣金百分比',
        'transport_fee' => '交通费',
    ],
];
