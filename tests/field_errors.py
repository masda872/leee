"""Acceptance checks for validation and retaining data in the failed form."""
from html.parser import HTMLParser

from final_acceptance import upload
from smoke import ACCOUNT, ADMIN_PASSWORD, CART, RUN, Client, add, confirm, passed, sql, user


class Inputs(HTMLParser):
    def __init__(self, source):
        super().__init__()
        self.entries = []
        self.feed(source)

    def handle_starttag(self, tag, attrs):
        self.entries.append((tag, dict(attrs)))


def field_error(page, field):
    entries = Inputs(page).entries
    invalid = [(i, attrs) for i, (tag, attrs) in enumerate(entries)
               if tag in ('input', 'textarea', 'select') and attrs.get('name') == field
               and attrs.get('aria-invalid') == 'true']
    assert len(invalid) == 1, (field, invalid)
    index, control = invalid[0]
    message_id = control['aria-describedby']
    assert any(attrs.get('id') == message_id and attrs.get('role') == 'alert'
               for _, attrs in entries[index+1:]), (field, message_id)
    assert 'SQLSTATE[' not in page and 'Stack trace:' not in page
    return control


def input_value(page, name, value):
    assert any(attrs.get('name') == name and attrs.get('value') == value
               for tag, attrs in Inputs(page).entries if tag == 'input'), (name, value)


def submit(client, url, action, **values):
    return client.post(url, client.get(url), action, **values)


def main():
    admin=Client()
    submit(admin, ACCOUNT, 'login', email='qa-admin@example.test', password=ADMIN_PASSWORD)
    guest=Client()
    secret='no-echo-' + 'Z'*80
    email=f'field-{RUN}@example.test'
    p=submit(guest,ACCOUNT,'register',name='Покупатель форм',email='bad address',password=secret)
    field_error(p,'email')
    input_value(p,'name','Покупатель форм')
    assert secret not in p
    p=submit(guest,ACCOUNT,'register',name='Покупатель форм',email=email,password=secret)
    field_error(p,'password')
    input_value(p,'email',email)
    assert secret not in p
    p=submit(guest,ACCOUNT,'login',email=email,password='')
    field_error(p,'password')
    input_value(p,'email',email)
    buyer=user('validation-buyer')
    email=f'validation-buyer-{RUN}@example.test'
    p=submit(guest,ACCOUNT,'register',name='Другая запись',email=email,password='Temporary test phrase')
    field_error(p,'email')
    assert 'уже зарегистрирован' in p
    passed('VAL01','Регистрация, вход, дубликат email, пустой и длинный пароль, сохранение полей без пароля')

    p=submit(buyer,ACCOUNT,'profile',name='Имя осталось',phone='abcd')
    field_error(p,'phone')
    input_value(p,'name','Имя осталось')
    assert 'Изменения сохранены' in submit(buyer,ACCOUNT,'profile',name='Имя осталось',phone='+7 999 111-22-33')
    p=upload(buyer,b'invalid photo')
    field_error(p,'avatar')
    assert 'avatar-settings" open' in p
    oversized=b'X'*(8*1024*1024+1)
    status,p=buyer.request(ACCOUNT,oversized,{'Content-Type':'application/x-www-form-urlencoded'})
    assert status==200 and 'Размер отправки превышает лимит сервера' in p
    assert 'Stack trace:' not in p and 'SQLSTATE[' not in p
    passed('VAL02','Профиль и аватар: валидный телефон принят, неверный отклонён, ошибка и данные в форме, превышение лимита POST обработано')

    offer=int(sql('SELECT id FROM catalog_offer WHERE id=1 AND stock_qty>reserved_qty'))
    add(buyer,offer)
    p=confirm(buyer,buyer.get(CART),phone='off',address='Проверочный адрес')
    field_error(p,'phone')
    input_value(p,'address','Проверочный адрес')
    p=confirm(buyer,buyer.get(CART),address='')
    field_error(p,'address')
    input_value(p,'phone','79990001122')
    p=confirm(buyer,buyer.get(CART),name=' ')
    field_error(p,'name')
    p=confirm(buyer,buyer.get(CART),method='Личный вертолёт')
    field_error(p,'method')
    p=submit(buyer,CART,'set',offer=offer,qty=10000)
    field_error(p,'qty')
    input_value(p,'qty','10000')
    p=buyer.get('/?q=Ambragio&min=2&max=1')
    field_error(p,'max')
    input_value(p,'q','Ambragio')
    assert 'catalog-options" open' in p
    assert 'Заказ оформлен' in confirm(buyer,buyer.get(CART))
    order_id=int(sql('SELECT MAX(id) FROM shop_order'))
    passed('VAL03','Оформление: имя, телефон, адрес и способ получения. Количество корзины и границы цены каталога')

    path=ACCOUNT+'?tab=catalog'
    brand='Марка '+RUN
    p=submit(admin,path,'brand',name='',old='Puredistance')
    field_error(p,'name')
    assert 'value="Puredistance" selected' in p
    assert 'Изменения сохранены' in submit(admin,path,'brand',name=brand,old='')
    p=submit(admin,path,'brand',name=brand,old='')
    field_error(p,'name')
    assert 'уже существует' in p
    p=submit(admin,path,'category',code='Заглавные!',title='Название осталось')
    field_error(p,'code')
    input_value(p,'title','Название осталось')
    assert 'Изменения сохранены' in submit(admin,path,'category',code='t-'+RUN,title='Категория')
    p=submit(admin,path,'category',code='t-'+RUN,title='',rename=1)
    field_error(p,'title')
    submit(admin,path,'brand',name='0',old='')
    assert 'Изменения сохранены' in submit(admin,path,'brand',name='Нулевая марка '+RUN,old='0')
    submit(admin,path,'category',code='0',title='Нулевая категория')
    assert 'Изменения сохранены' in submit(admin,path,'category',code='0',title='Изменённая категория',rename=1)
    passed('VAL04','Бренды и категории: обязательные поля, дубликат, проверка кода, изменение значения 0')

    edit=path+'&edit=0'
    p=submit(admin,edit,'product',id=0,name='Аромат из формы',brand=brand,description='',family='Свежие',
             **{'categories[]':'new'})
    field_error(p,'description')
    input_value(p,'name','Аромат из формы')
    assert f'value="{brand}" selected' in p
    assert 'name="categories[]" value="new" checked' in p
    edit=path+'&edit=4'
    sku=sql('SELECT sku FROM catalog_offer WHERE id=1')
    values=dict(id=0,product=4,label='Проверочный вариант',sku=sku,volume='12,50',format='Флакон',
                concentration='Парфюмерная вода',price='12,34',stock=0)
    p=submit(admin,edit,'offer',**(values|{'price':'12,345'}))
    field_error(p,'price')
    input_value(p,'label','Проверочный вариант')
    input_value(p,'volume','12,50')
    p=submit(admin,edit,'offer',**values)
    field_error(p,'sku')
    assert 'уже используется' in p
    p=submit(admin,edit,'offer',**(values|{'stock':4294967296}))
    field_error(p,'stock')
    passed('VAL05','Аромат и вариант: сохранены описание, категория, бренд и числа. Проверены цена, SKU и максимальный склад')

    original=int(sql('SELECT stock_qty FROM catalog_offer WHERE id=1'))
    sql(f'UPDATE catalog_offer SET stock_qty={original+4} WHERE id=1')
    stock_fields=values|{'id':1,'original_stock':original,'stock':original,'label':'Проверка конфликта'}
    p=submit(admin,edit,'offer',**stock_fields)
    current=field_error(p,'stock')
    assert current['value']==str(original+4)
    input_value(p,'label','Проверка конфликта')
    assert 'Изменения сохранены' in submit(admin,edit,'offer',**(stock_fields|{'stock':original+4,'original_stock':original+4}))
    assert sql('SELECT stock_qty FROM catalog_offer WHERE id=1')==str(original+4)
    passed('VAL06','Конфликт остатков: повторное сохранение сохраняет поступивший товар и другие введённые поля')

    path=ACCOUNT+'?tab=supplies'
    field_error(submit(admin,path,'supplier_create',name=' '),'name')
    supplier=int(sql('SELECT MIN(id) FROM supplier'))
    p=submit(admin,path,'supply_create',supplier=supplier,reference='')
    field_error(p,'reference')
    assert f'value="{supplier}" selected' in p
    p=submit(admin,path,'supply_create',supplier=2147483647,reference='Номер остался')
    field_error(p,'supplier')
    input_value(p,'reference','Номер остался')
    submit(admin,path,'supply_create',supplier=supplier,reference='edge-'+RUN)
    supply=int(sql('SELECT MAX(id) FROM supply'))
    detail=path+'&document='+str(supply)
    assert 'хотя бы одну' in submit(admin,detail,'supply_receive',id=supply)
    p=submit(admin,detail,'supply_line',id=supply,offer=1,quantity=2,cost='-1')
    field_error(p,'cost')
    input_value(p,'quantity','2')
    assert 'value="1" selected' in p
    field_error(submit(admin,detail,'supply_line',id=supply,offer=1,quantity=2147483648,cost='1'),'quantity')
    passed('VAL07','Поставщики и поставка: поля, несуществующий поставщик, пустая приёмка, границы количества и цены')

    sales=ACCOUNT+'?tab=sales'
    p=submit(admin,sales,'state',id=order_id,status='completed')
    field_error(p,'status')
    period=ACCOUNT+'?tab=reports'
    p=admin.get(period+'&from=2026-02-01&until=2026-01-31')
    field_error(p,'until')
    input_value(p,'from','2026-02-01')
    field_error(admin.get(period+'&from=2026-02-29'),'from')
    field_error(admin.get(sales+'&id=2147483648'),'id')
    uid=int(sql(f"SELECT id FROM member WHERE email='{email}'"))
    p=submit(admin,ACCOUNT+'?tab=users','user',id=uid,enabled=2)
    assert 'от 0 до 1' in p and sql(f'SELECT active FROM member WHERE id={uid}')=='1'
    assert buyer.request(sales)[0]==403
    passed('VAL08','Заказы, отчётность, покупатели: недоступный переход, даты и ID, границы действия, роль')

    p=submit(buyer,ACCOUNT,'review',product=4,rating=6,body='Текст отзыва остался.')
    field_error(p,'rating')
    assert 'Текст отзыва остался.' in p
    p=submit(buyer,ACCOUNT,'review',product=4,rating=5,body='Коротко')
    field_error(p,'body')
    assert 'selected>5' in p and 'Коротко' in p
    submit(buyer,ACCOUNT,'review',product=4,rating=5,body='А'*10)
    path=ACCOUNT+'?tab=moderate'
    rid=int(sql(f'SELECT id FROM review WHERE member_id={uid} AND perfume_id=4'))
    field_error(submit(admin,path,'moderate',id=rid,status='incorrect'),'status')
    assert 'Изменения сохранены' in submit(admin,path,'moderate',id=rid,status='published')
    passed('VAL09','Отзыв и модерация: границы оценки и длины, возвращение на карточку, явное решение модератора')


if __name__=='__main__':
    main()
