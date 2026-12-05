"""Final checks for documents, account UI and stock; run after smoke.py on a fresh test installation."""
from pathlib import Path
import os
from smoke import ACCOUNT, ADMIN_PASSWORD, BASE, CART, RUN, Client, add, admin_action, confirm, sql, user, value


def download(client, route):
    with client.open(BASE + route) as response:
        assert 'attachment' in response.headers['Content-Disposition']
        assert 'private' in response.headers['Cache-Control']
        assert response.headers.get_content_type() == 'text/html'
        return response.read().decode()


def upload(client, image, action='avatar'):
    boundary = 'myscent-' + RUN
    fields = {'csrf': value(client.get(ACCOUNT), 'csrf'), 'action': action}
    parts = [f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{val}\r\n'.encode()
             for key, val in fields.items()]
    parts += [f'--{boundary}\r\nContent-Disposition: form-data; name="avatar"; filename="profile.jpg"\r\n'
              'Content-Type: image/jpeg\r\n\r\n'.encode(), image, f'\r\n--{boundary}--\r\n'.encode()]
    return client.request(ACCOUNT, b''.join(parts), {'Content-Type': 'multipart/form-data; boundary=' + boundary})[1]


def main():
    admin=Client()
    admin.post(ACCOUNT,admin.get(ACCOUNT),'login',email='qa-admin@example.test',password=ADMIN_PASSWORD)
    buyer=user('release-buyer')
    other=user('release-other')
    guest=Client()
    offer=int(sql("SELECT id FROM catalog_offer WHERE sku='MP-RAHMA'"))
    assert sql(f'SELECT price IS NULL FROM catalog_offer WHERE id={offer}')=='1'
    supplier=int(sql('SELECT MIN(id) FROM supplier'))
    admin_action(admin,'supplies','supply_create',supplier=supplier,reference='release-'+RUN)
    supply=int(sql(f'SELECT MAX(id) FROM supply WHERE supplier_id={supplier}'))
    admin_action(admin,'supplies','supply_line',id=supply,offer=offer,quantity=3,cost='100,50')
    admin_action(admin,'supplies','supply_receive',id=supply)
    assert 'В наличии · Цена уточняется' in buyer.get('/?q=Rahma')
    assert add(buyer,offer,422)['count']==0
    assert sql(f'SELECT CONCAT(stock_qty,":",reserved_qty) FROM catalog_offer WHERE id={offer}')=='3:0'
    print('FNL01 | PASS | Приёмка, остаток, резерв и товар без цены')
    invoice_route=f'/document.php?type=supply-invoice&id={supply}'
    supply_upd_route=f'/document.php?type=supply-upd&id={supply}'
    invoice=download(admin,invoice_route)
    upd=download(admin,supply_upd_route)
    assert f'НАК-П-{supply}' in invoice and f'УПД-П-{supply}' in upd
    assert '301,50' in invoice and 'MP-RAHMA' in invoice and 'Проект УПД' in upd
    assert buyer.request(invoice_route)[0]==404 and guest.request(supply_upd_route)[0]==404
    sql(f"UPDATE catalog_offer SET sku='TMP-QA-{RUN}' WHERE id={offer}")
    assert download(admin,invoice_route)==invoice
    sql(f"UPDATE catalog_offer SET sku='MP-RAHMA' WHERE id={offer}")
    admin_action(admin,'supplies','supply_create',supplier=supplier,reference='large-'+RUN)
    large=int(sql(f'SELECT MAX(id) FROM supply WHERE supplier_id={supplier}'))
    admin_action(admin,'supplies','supply_line',id=large,offer=offer,quantity=2000000000,cost='9999999999.99')
    large_doc=download(admin,f'/document.php?type=supply-invoice&id={large}')
    assert '19 999 999 999 980 000 000,00' in large_doc
    print('FNL02 | PASS | Накладная и УПД, разные номера, границы расчёта, снимок и права доступа')
    page=buyer.get('/?aroma=4')
    assert 'aria-pressed="false"' in page
    page=buyer.post(ACCOUNT,page,'favorite',product=4,mode='add',return_to='detail')
    buyer.post(ACCOUNT,page,'favorite',product=4,mode='add',return_to='detail')
    assert 'aria-pressed="true"' in buyer.get('/?aroma=4')
    assert buyer.get(ACCOUNT+'?tab=favorites').count('Ambragio')==1
    assert 'cabinet-thumb' in buyer.get(ACCOUNT+'?tab=favorites')
    buyer.post(ACCOUNT,page,'favorite',product=4,mode='remove',return_to='detail')
    assert 'aria-pressed="false"' in buyer.get('/?aroma=4')
    assert 'Войти, чтобы добавить в избранное' in guest.get('/?aroma=4')
    buyer.post(ACCOUNT,page,'review',product=4,rating=5,body='Проверочный отзыв итоговой версии.')
    assert 'cabinet-thumb' in buyer.get(ACCOUNT+'?tab=reviews')
    assert 'cabinet-thumb' in admin.get(ACCOUNT+'?tab=catalog')
    print('FNL03 | PASS | Сердечко, сохранение, удаление, защита от дублей и миниатюры')
    assert '<details class="avatar-settings">' in buyer.get(ACCOUNT)
    assert 'default-avatar' in buyer.get(ACCOUNT)
    assert 'изображение' in upload(buyer,b'ordinary text').lower()
    assert 'role="alert"' in upload(buyer,b'x'*(2*1024*1024+1))
    first=buyer.open(BASE+'/photo.php?id=4').read()
    second=buyer.open(BASE+'/photo.php?id=5').read()
    assert 'role="alert"' not in upload(buyer,first)
    image_before=buyer.open(BASE+'/avatar.php').read()
    assert 'role="alert"' not in upload(buyer,second)
    image_after=buyer.open(BASE+'/avatar.php').read()
    assert image_before!=image_after
    buyer_id=int(sql(f"SELECT id FROM member WHERE email='release-buyer-{RUN}@example.test'"))
    assert f'/avatar.php?id={buyer_id}' in admin.get(ACCOUNT+'?tab=users')
    assert other.request('/avatar.php?id='+str(buyer_id))[0]==404
    buyer.post(ACCOUNT,buyer.get(ACCOUNT),'avatar_remove')
    assert buyer.request('/avatar.php')[0]==404
    print('FNL04 | PASS | Аватар, замена, удаление, видимость и границы файла')
    order_ids=[]
    for item in [1,2]:
        add(buyer,item)
        assert 'Заказ оформлен' in confirm(buyer,buyer.get(CART))
        order_ids.append(int(sql('SELECT MAX(id) FROM shop_order')))
    first,last=order_ids
    sql(f"UPDATE shop_order SET created='2001-02-03 23:59:59' WHERE id={first}")
    sql(f"UPDATE shop_order SET created='2001-02-04 00:00:00' WHERE id={last}")
    sales=ACCOUNT+'?tab=sales'
    listing=admin.get(sales)
    assert f'Заказ №{first}' in listing and f'Заказ №{last}' in listing
    period='&from=2001-02-03&until=2001-02-03'
    report_period=admin.get(ACCOUNT+'?tab=reports'+period)
    filtered=admin.get(sales+period)
    assert f'Заказ №{first}' in filtered and f'Заказ №{last}' not in filtered
    assert 'Заказов: 1' in report_period
    assert 'Начальная дата' in admin.get(sales+'&from=2001-02-04&until=2001-02-03')
    assert 'cabinet-thumb' in buyer.get(ACCOUNT+'?tab=orders')
    route=f'/document.php?type=order-upd&id={first}'
    order_doc=download(buyer,route)
    assert f'УПД-З-{first}' in order_doc and 'Ambragio' in order_doc
    assert download(admin,route)==order_doc
    assert other.request(route)[0]==404 and guest.request(route)[0]==404
    print('FNL05 | PASS | Заказы, календарный период, миниатюры, документы владельца')

    assert guest.request('/?aroma=1')[0]==404
    assert add(guest,137,422)['count']==0
    admin_action(admin,'catalog','product',id=1,name='Ambre du Soir',brand='Atelier MyScent',
                 family='Восточные',description='Проверочная публикация ранее скрытого аромата.',active=1)
    assert 'id="aroma-1"' in guest.get('/?q=Ambre+du+Soir')
    assert guest.request('/?aroma=1')[0]==200
    print('FNL06 | PASS | Ранее скрытая карточка появляется после публикации, а до неё прямое добавление отклоняется')

    if filename := os.environ.get('MYSCENT_FINAL_TEST_OUTPUT'):
        out=Path(filename)
        out.mkdir(parents=True,exist_ok=True)
        for name,html in [('Образец_накладной.html', invoice),('Проект_УПД_заказа.html',order_doc),('Проект_УПД_поставки.html',upd)]:
            (out/name).write_text(html,encoding='utf-8')


if __name__=='__main__':
    main()
